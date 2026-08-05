<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Commission\App\Contracts\CommissionServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementGenerationServiceInterface;
use Modules\SettlementPayout\App\DTOs\SettlementGenerationData;
use Modules\SettlementPayout\App\DTOs\SettlementGenerationResult;
use Modules\SettlementPayout\App\Enums\SettlementLineType;
use Modules\SettlementPayout\App\Enums\SettlementStatus;
use Modules\SettlementPayout\App\Models\Settlement;
use Modules\SettlementPayout\App\Models\SettlementLine;
use Modules\SettlementPayout\App\Repositories\SettlementLineRepository;
use Modules\SettlementPayout\App\Repositories\SettlementRepository;
use Modules\SettlementPayout\App\Repositories\TenantVendorSettlementSettingRepository;
use Modules\SettlementPayout\App\Support\SettlementMath;
use Modules\SettlementPayout\App\Support\SourceEventKeyBuilder;

/**
 * Transactional, idempotent settlement generation (US2 / REQ-058-003..008).
 *
 * The whole close is one DB transaction: lock/create the period, collect
 * eligible Commission sources, write signed lines, derive totals/snapshot/hash,
 * mark Commission sources settled, and transition to `closed`. Any failure
 * rolls back every effect — no closed partial statement survives.
 */
class SettlementGenerationService implements SettlementGenerationServiceInterface
{
    public function __construct(
        private readonly SettlementRepository $settlements,
        private readonly SettlementLineRepository $lines,
        private readonly TenantVendorSettlementSettingRepository $settings,
        private readonly CommissionServiceInterface $commission,
    ) {}

    public function generate(SettlementGenerationData $data): SettlementGenerationResult
    {
        // Exact-duplicate idempotency: a statement already exists for this period.
        $existing = Settlement::where('tenant_id', $data->tenantId)
            ->where('vendor_id', $data->vendorId)
            ->where('currency_id', $data->currencyId)
            ->where('period_start', $data->period->start)
            ->where('period_end', $data->period->end)
            ->first();
        if ($existing !== null) {
            return SettlementGenerationResult::existing($existing);
        }

        // Overlap rejection (REQ-058-002).
        $overlap = $this->settlements->findOverlap(
            $data->tenantId,
            $data->vendorId,
            $data->currencyId,
            $data->period->start,
            $data->period->end,
        );
        if ($overlap !== null) {
            return SettlementGenerationResult::existing($overlap);
        }

        return DB::transaction(function () use ($data): SettlementGenerationResult {
            $sources = $this->commission->settlementSources(
                $data->tenantId,
                $data->vendorId,
                $data->currencyId,
                $data->period->start,
                $data->period->end,
            );

            // Carry-forward: a pending signed carry line from a prior negative/
            // below-minimum settlement for the same scope is included exactly once.
            $carryLine = $this->lines->findCarryForwardForConsumption(
                $data->tenantId,
                $data->vendorId,
                $data->currencyId,
            );
            $carryAmount = $carryLine?->amount ?? null;

            $hasActivity = ! empty($sources) || $carryLine !== null;

            // Ad-hoc empty request returns a no-activity result (no statement).
            if (! $hasActivity && ! $data->scheduled) {
                return SettlementGenerationResult::noActivity();
            }

            $statement = $this->createGeneratingStatement($data);
            $net = '0.00';
            $gross = '0.00';
            $commissionDeduction = '0.00';
            $hashLines = [];

            foreach ($sources as $source) {
                // Sign: commission source rows are vendor credits (positive);
                // adjustments may be negative (clawbacks). The amount already
                // carries the correct sign from Commission.
                $amount = SettlementMath::normalizeScale($source['amount']);
                $lineType = $source['kind'] === 'adjustment'
                    ? SettlementLineType::MANUAL_ADJUSTMENT
                    : SettlementLineType::COMMISSION;
                $key = $source['kind'] === 'adjustment'
                    ? SourceEventKeyBuilder::forAdjustment($data->tenantId, (int) $source['id'])
                    : SourceEventKeyBuilder::forCommission($data->tenantId, (int) $source['id']);

                // Skip any source whose key already has a line (race safety).
                if ($this->lines->existsForSourceKey($data->tenantId, $key)) {
                    continue;
                }

                $this->writeLine(
                    statement: $statement,
                    data: $data,
                    amount: $amount,
                    lineType: $lineType,
                    sourceEventKey: $key,
                    sourceKind: $source['kind'],
                    sourceId: (int) $source['id'],
                    effectiveAt: $source['effective_at'],
                );

                $net = SettlementMath::add($net, $amount);
                $gross = SettlementMath::add($gross, $amount);
                if ($source['kind'] === 'commission') {
                    $commissionDeduction = SettlementMath::add($commissionDeduction, $amount);
                }
                $hashLines[] = [
                    'source_event_key' => $key,
                    'line_type' => $lineType->value,
                    'amount' => $amount,
                ];
            }

            // Consume carry-forward once.
            if ($carryLine !== null) {
                $amount = SettlementMath::normalizeScale($carryLine->amount);
                $key = SourceEventKeyBuilder::forCarryForward($data->tenantId, (int) $carryLine->settlement_id);
                if (! $this->lines->existsForSourceKey($data->tenantId, $key)) {
                    $this->writeLine(
                        statement: $statement,
                        data: $data,
                        amount: $amount,
                        lineType: SettlementLineType::CARRY_FORWARD,
                        sourceEventKey: $key,
                        sourceKind: 'carry_forward',
                        sourceId: (int) $carryLine->settlement_id,
                        effectiveAt: (string) $carryLine->effective_at,
                        originalLineId: $carryLine->id,
                    );
                    $net = SettlementMath::add($net, $amount);
                    $hashLines[] = [
                        'source_event_key' => $key,
                        'line_type' => SettlementLineType::CARRY_FORWARD->value,
                        'amount' => $amount,
                    ];
                }
            }

            $hash = SourceEventKeyBuilder::calculationHash($hashLines);
            $totals = $this->commission->settlementTotals(
                $data->tenantId,
                $data->vendorId,
                $data->currencyId,
                $data->period->start,
                $data->period->end,
            );

            $statement->gross_amount = $gross;
            $statement->commission_amount = SettlementMath::normalizeScale((string) $totals['gross_commission']);
            $statement->net_amount = $net;
            $statement->calculation_hash = $hash;
            $statement->settings_snapshot = $this->snapshotSettings($data);
            $statement->closed_at = now();
            $statement->status = SettlementStatus::CLOSED;
            $statement->save();

            // Mark Commission sources settled — failure rolls the whole tx back.
            $this->commission->markSettled(
                $data->tenantId,
                $data->vendorId,
                $data->currencyId,
                $data->period->start,
                $data->period->end,
            );

            // Below-minimum / negative balance: record a carry-forward for the
            // next settlement and create no payout (REQ-058-008).
            $this->maybeRecordCarryForward($statement, $data);

            return $hasActivity
                ? SettlementGenerationResult::created($statement->fresh())
                : SettlementGenerationResult::zero($statement->fresh());
        });
    }

    private function createGeneratingStatement(SettlementGenerationData $data): Settlement
    {
        $statement = new Settlement([
            'tenant_id' => $data->tenantId,
            'vendor_id' => $data->vendorId,
            'currency_id' => $data->currencyId,
            'settlement_number' => $this->nextSettlementNumber($data->tenantId),
            'period_start' => $data->period->start,
            'period_end' => $data->period->end,
            'gross_amount' => '0.00',
            'commission_amount' => '0.00',
            'net_amount' => '0.00',
            'carry_forward_amount' => '0.00',
            'status' => SettlementStatus::GENERATING,
        ]);
        $statement->save();

        return $statement;
    }

    private function writeLine(
        Settlement $statement,
        SettlementGenerationData $data,
        string $amount,
        SettlementLineType $lineType,
        string $sourceEventKey,
        string $sourceKind,
        int $sourceId,
        string $effectiveAt,
        ?int $originalLineId = null,
    ): SettlementLine {
        $line = new SettlementLine([
            'tenant_id' => $data->tenantId,
            'settlement_id' => $statement->id,
            'vendor_id' => $data->vendorId,
            'currency_id' => $data->currencyId,
            'amount' => $amount,
            'line_type' => $lineType,
            'source_event_key' => $sourceEventKey,
            'effective_at' => $effectiveAt,
            'original_settlement_line_id' => $originalLineId,
            'source_type' => $sourceKind,
            'source_id' => $sourceId,
            'description' => $lineType->label(),
            'metadata' => null,
        ]);
        $line->save();

        return $line;
    }

    /**
     * If the closed net is negative or below the relationship minimum, record
     * a signed carry-forward line that the next settlement consumes once.
     */
    private function maybeRecordCarryForward(Settlement $statement, SettlementGenerationData $data): void
    {
        $setting = $this->settings->findForRelationship($data->tenantId, $data->vendorId);
        $minimum = $setting?->minimum_payout_amount ?? '0.00';

        $needsCarry = SettlementMath::isNegative($statement->net_amount)
            || SettlementMath::cmp($statement->net_amount, $minimum) < 0;

        if (! $needsCarry || SettlementMath::isZero($statement->net_amount)) {
            return;
        }

        $statement->carry_forward_amount = SettlementMath::normalizeScale($statement->net_amount);
        $statement->save();

        $key = SourceEventKeyBuilder::forCarryForward($data->tenantId, (int) $statement->id);
        if ($this->lines->existsForSourceKey($data->tenantId, $key)) {
            return;
        }

        $carry = new SettlementLine([
            'tenant_id' => $data->tenantId,
            'vendor_id' => $data->vendorId,
            'currency_id' => $data->currencyId,
            'settlement_id' => $statement->id,
            'amount' => SettlementMath::normalizeScale($statement->net_amount),
            'line_type' => SettlementLineType::CARRY_FORWARD,
            'source_event_key' => $key,
            'effective_at' => now()->toIso8601String(),
            'source_type' => 'carry_forward',
            'source_id' => (int) $statement->id,
            'description' => SettlementLineType::CARRY_FORWARD->label(),
        ]);
        $carry->save();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function snapshotSettings(SettlementGenerationData $data): ?array
    {
        $setting = $this->settings->findForRelationship($data->tenantId, $data->vendorId);
        if ($setting === null) {
            return null;
        }

        return [
            'cadence' => $setting->cadence?->value,
            'timezone' => $setting->timezone,
            'payout_delay_days' => $setting->payout_delay_days,
            'minimum_payout_amount' => (string) $setting->minimum_payout_amount,
            'currency_id' => $setting->currency_id,
            'period' => ['start' => $data->period->start, 'end' => $data->period->end, 'timezone' => $data->period->timezone],
        ];
    }

    private function nextSettlementNumber(int $tenantId): string
    {
        $prefix = (string) config('settlementpayout.numbers.settlement_prefix', 'STL-');
        $latest = Settlement::where('tenant_id', $tenantId)
            ->whereNotNull('settlement_number')
            ->orderByDesc('id')
            ->value('settlement_number');
        $next = $latest === null ? 1 : ((int) ltrim((string) str_replace($prefix, '', $latest), '0') + 1);

        return $prefix.str_pad((string) $next, 8, '0', STR_PAD_LEFT);
    }
}
