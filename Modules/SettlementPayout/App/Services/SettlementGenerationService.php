<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\Commission\App\Contracts\CommissionServiceInterface;
use Modules\Commission\App\Contracts\CommissionSettlementReviewReadInterface;
use Modules\Commission\App\Exceptions\CommissionSettlementSourceHold;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Exceptions\RefundSettlementEvidenceException;
use Modules\SettlementPayout\App\Contracts\MerchantStatementReconciliationInterface;
use Modules\SettlementPayout\App\Contracts\PayoutHoldPolicyInterface;
use Modules\SettlementPayout\App\Contracts\SettlementFinanceExceptionServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementGenerationServiceInterface;
use Modules\SettlementPayout\App\DTOs\SettlementGenerationData;
use Modules\SettlementPayout\App\DTOs\SettlementGenerationResult;
use Modules\SettlementPayout\App\DTOs\SettlementPeriod;
use Modules\SettlementPayout\App\Enums\SettlementExceptionReason;
use Modules\SettlementPayout\App\Enums\SettlementLineType;
use Modules\SettlementPayout\App\Enums\SettlementStatus;
use Modules\SettlementPayout\App\Exceptions\DuplicateSettlementPeriodException;
use Modules\SettlementPayout\App\Exceptions\InvalidSettlementPeriodException;
use Modules\SettlementPayout\App\Exceptions\SettlementCurrencyMismatchException;
use Modules\SettlementPayout\App\Exceptions\SettlementPaymentEvidenceHold;
use Modules\SettlementPayout\App\Exceptions\SettlementSourceBlockedException;
use Modules\SettlementPayout\App\Exceptions\UnresolvedCommissionCaptureException;
use Modules\SettlementPayout\App\Models\Settlement;
use Modules\SettlementPayout\App\Models\SettlementLine;
use Modules\SettlementPayout\App\Models\TenantVendorSettlementSetting;
use Modules\SettlementPayout\App\Repositories\SettlementCurrencyRepository;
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
        private readonly MerchantStatementReconciliationInterface $reconciliation,
        private readonly CommissionSettlementReviewReadInterface $reviewEvidence,
        private readonly SettlementFinanceExceptionServiceInterface $financeExceptions,
        private readonly SettlementCurrencyRepository $currencies,
        private readonly SettlementPaymentEvidenceService $paymentEvidence,
        private readonly PayoutHoldPolicyInterface $payoutHold,
    ) {}

    public function generate(SettlementGenerationData $data): SettlementGenerationResult
    {
        try {
            $start = CarbonImmutable::parse($data->period->start, 'UTC')->utc();
            $end = CarbonImmutable::parse($data->period->end, 'UTC')->utc();
        } catch (\Throwable) {
            throw new InvalidSettlementPeriodException;
        }
        if (! $end->gt($start) || $start->microsecond !== 0 || $end->microsecond !== 0) {
            throw new InvalidSettlementPeriodException;
        }
        $data = new SettlementGenerationData($data->tenantId, $data->vendorId, $data->currencyId,
            new SettlementPeriod($start->toIso8601String(), $end->toIso8601String(), $data->period->timezone),
            $data->scheduled);
        // Existing historical statements remain idempotently retrievable;
        // only a new close is subject to the elapsed-window constraint.
        $existing = $this->findExistingOrOverlap($data);
        if ($existing !== null) {
            return SettlementGenerationResult::existing($existing);
        }
        if ($end->gt(CarbonImmutable::now('UTC'))) {
            throw new InvalidSettlementPeriodException;
        }

        try {
            return DB::transaction(function () use ($data): SettlementGenerationResult {
                $this->settlements->lockTenant($data->tenantId);
                // Serialize concurrent generate() calls for the same tenant-vendor
                // relationship: lock the settings row (or the whole table if no
                // settings row exists yet) so two racing requests for the same
                // period can never both pass the duplicate/overlap check below.
                $setting = $this->settings->lockForRelationship($data->tenantId, $data->vendorId);

                $this->assertApprovedRelationship($data->tenantId, $data->vendorId);

                // Re-check inside the lock: another request may have just
                // committed the same period while we were waiting for it.
                $raced = $this->findExistingOrOverlap($data);
                if ($raced !== null) {
                    return SettlementGenerationResult::existing($raced);
                }
                $terms = $this->snapshotSettings($setting);
                if ($setting !== null && (int) $setting->currency_id !== $data->currencyId) {
                    $terms = $data->scheduled ? null : $this->currencies->windDownTerms($setting, $data->currencyId);
                    if ($terms === null) {
                        throw new SettlementCurrencyMismatchException;
                    }
                }

                return $this->generateLocked($data, $terms);
            });
        } catch (SettlementSourceBlockedException $blocked) {
            // Retain the evidence after rolling back the attempted statement close.
            $this->financeExceptions->recordBlocked($data, $blocked);
            if ($blocked->sourceHold->reason === SettlementExceptionReason::FUNDED_CAPTURE->key()) {
                throw new UnresolvedCommissionCaptureException($blocked);
            }
            throw $blocked;
        } catch (QueryException $e) {
            // Last-resort safety net: a duplicate period or settlement/payout
            // number slipped past the lock (e.g. a concurrent transaction that
            // started before ours acquired the row lock). The unique index is
            // the real guarantee; recover gracefully instead of surfacing a 500.
            if (! $this->isUniqueConstraintViolation($e)) {
                throw $e;
            }

            $existing = $this->findExistingOrOverlap($data);

            return $existing !== null
                ? SettlementGenerationResult::existing($existing)
                : throw $e;
        }
    }

    private function findExistingOrOverlap(SettlementGenerationData $data): ?Settlement
    {
        $existing = Settlement::where('tenant_id', $data->tenantId)
            ->where('vendor_id', $data->vendorId)
            ->where('currency_id', $data->currencyId)
            ->where('period_start', CarbonImmutable::parse($data->period->start, 'UTC')->format('Y-m-d H:i:s'))
            ->where('period_end', CarbonImmutable::parse($data->period->end, 'UTC')->format('Y-m-d H:i:s'))
            ->first();
        if ($existing !== null) {
            return $existing;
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
            throw DuplicateSettlementPeriodException::forWindow(
                $data->period->start, $data->period->end);
        }

        return null;
    }

    private function isUniqueConstraintViolation(QueryException $e): bool
    {
        // SQLSTATE 23000 (integrity constraint violation) covers MySQL 1062
        // (duplicate entry) and SQLite's unique constraint failure alike.
        return $e->getCode() === '23000';
    }

    private function assertApprovedRelationship(int $tenantId, int $vendorId): void
    {
        $approved = DB::table('tenant_vendors')
            ->where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('status', 2) // APPROVED
            ->exists();

        if (! $approved) {
            abort(404);
        }
    }

    private function generateLocked(SettlementGenerationData $data, ?array $terms): SettlementGenerationResult
    {
        $sources = [];
        $selection = $this->lines->postedSourceSelection($data->tenantId, $data->vendorId, $data->currencyId);
        foreach ($this->sourceWindows($data) as [$from, $to]) {
            try {
                $hold = $this->reviewEvidence->fundedCaptureHold($data->tenantId, $data->vendorId, $data->currencyId, $from, $to);
                if ($hold !== null) {
                    throw $hold;
                }
                $candidates = $this->commission->settlementSources(
                    $data->tenantId, $data->vendorId, $data->currencyId, $from, $to, replayMissingReversals: true, selection: $selection,
                );
            } catch (CommissionSettlementSourceHold|RefundSettlementEvidenceException $hold) {
                throw new SettlementSourceBlockedException($hold, $from, $to);
            }
            array_push($sources, ...$this->unacceptedSources($data, $candidates));
        }
        $orderIds = array_values(array_unique(array_filter(array_column($sources, 'order_id'))));
        $refundAmounts = [];
        foreach ($sources as $source) {
            if ($source['kind'] === 'refund') {
                $id = (int) $source['refund_id'];
                $refundAmounts[$id] = SettlementMath::add($refundAmounts[$id] ?? '0.00', $source['amount']);
            }
        }
        try {
            $this->paymentEvidence->assertCustody($data->tenantId, $orderIds, array_keys($refundAmounts), $data->period->end);
            $this->paymentEvidence->assertSharedMovementCoverage($data->tenantId, $orderIds);
            $this->paymentEvidence->assertRefundCoverage($data->tenantId, $orderIds);
            foreach ($this->paymentEvidence->postingSources($data->tenantId, $data->vendorId, $data->currencyId, $data->period->end, $refundAmounts) as $movement) {
                $sources[] = $movement;
            }
        } catch (SettlementPaymentEvidenceHold $hold) {
            throw new SettlementSourceBlockedException($hold, $data->period->start, $data->period->end);
        }
        foreach ($this->settlements->unpostedPayoutReturns($data->tenantId, $data->vendorId, $data->currencyId, $data->period->end) as $return) {
            $sources[] = [
                'id' => (int) $return->id, 'kind' => 'payout_return', 'amount' => (string) $return->amount,
                'key' => SourceEventKeyBuilder::forFinancialSource($data->tenantId, 'payout_return', (int) $return->id),
                'effective_at' => $return->effective_at, 'payout_id' => (int) $return->payout_id,
            ];
        }

        // BE-4 payout hold: the credits of orders whose delivered/completed
        // date is still inside the tenant's payout hold window are deferred
        // to a later statement, while their debits (refunds, reversals) keep
        // posting now — so a refund inside the return window is deducted
        // before the vendor is paid out.
        $heldOrderIds = $this->payoutHeldOrderIds($data, $sources);
        if ($heldOrderIds !== []) {
            $sources = array_values(array_filter($sources, static function (array $source) use ($heldOrderIds): bool {
                return ! (isset($source['order_id'])
                    && in_array((int) $source['order_id'], $heldOrderIds, true)
                    && in_array($source['kind'], ['sale', 'commission', 'coupon_funding', 'price_list_funding'], true));
            }));
        }

        // BE-4: a refunded shipping amount on a vendor-fulfilled order
        // produces a vendor settlement debit the same way line refunds do
        // (the commission clawback path reads refund_items only and never
        // saw the header-level shipping column).
        foreach ($this->shippingRefundSources($data) as $shippingSource) {
            $sources[] = $shippingSource;
        }

        // Carry-forward: a pending signed carry line from a prior negative/
        // below-minimum settlement for the same scope is included exactly once.
        $carries = $this->settlements->pendingCarries(
            $data->tenantId,
            $data->vendorId,
            $data->currencyId,
            $data->period->start,
        );
        $hasActivity = ! empty($sources) || $carries->isNotEmpty();

        // Ad-hoc empty request returns a no-activity result (no statement).
        if (! $hasActivity && ! $data->scheduled) {
            return SettlementGenerationResult::noActivity();
        }

        $statement = $this->createGeneratingStatement($data);
        $net = '0.00';
        $gross = '0.00';
        $commissionDeduction = '0.00';
        $hashLines = [];
        $sourceManifest = [];
        $commissionIds = [];

        foreach ($sources as $source) {
            // Commission's v2 public source contract supplies signed vendor
            // effects: gross sales are credits; fees and refunds are debits.
            $amount = SettlementMath::normalizeScale($source['amount']);
            $lineType = match ($source['kind']) {
                'sale', 'coupon_funding', 'price_list_funding' => SettlementLineType::SALE,
                'commission', 'commission_reversal' => SettlementLineType::COMMISSION,
                'refund', 'refund_shipping', 'coupon_funding_reversal', 'price_list_funding_reversal' => SettlementLineType::REFUND,
                'manual_adjustment' => SettlementLineType::MANUAL_ADJUSTMENT,
                'payout_return' => SettlementLineType::PAYOUT_RETURN,
                'chargeback' => SettlementLineType::CHARGEBACK,
                'chargeback_reversal' => SettlementLineType::CHARGEBACK_REVERSAL,
                'seller_cod_collected', 'seller_cod_refunded' => SettlementLineType::COD_CUSTODY,
                default => throw new \LogicException('Unsupported vendor settlement source kind.'),
            };
            $key = $source['key'];
            $effectiveAt = $source['effective_at'];
            $metadata = array_filter(array_intersect_key($source, array_flip(['order_id', 'order_item_id', 'refund_id', 'commission_id', 'payout_id'])),
                static fn ($reference) => $reference !== null);
            if (CarbonImmutable::parse($effectiveAt, 'UTC')->lt(CarbonImmutable::parse($data->period->start, 'UTC'))) {
                $metadata['source_effective_at'] = $effectiveAt;
                $effectiveAt = $data->period->start;
            }
            if (isset($source['source_settlement_id'])) {
                $metadata['source_settlement_id'] = $source['source_settlement_id'];
            }

            $this->writeLine(
                statement: $statement,
                data: $data,
                amount: $amount,
                lineType: $lineType,
                sourceEventKey: $key,
                sourceKind: $source['kind'],
                sourceId: (int) $source['id'],
                effectiveAt: $effectiveAt,
                metadata: $metadata ?: null,
            );
            if (isset($source['payment_evidence_id'])) {
                $this->paymentEvidence->markPosted($data->tenantId, $source['payment_evidence_id']);
            }

            $net = SettlementMath::add($net, $amount);
            if ($lineType === SettlementLineType::SALE) {
                $gross = SettlementMath::add($gross, $amount);
            }
            if ($source['kind'] === 'commission') {
                $commissionDeduction = SettlementMath::add($commissionDeduction, bcmul($amount, '-1', 2));
                $commissionIds[] = (int) $source['id'];
            }
            $sourceManifest[] = ['source_event_key' => $key, 'source_type' => $source['kind'],
                'source_id' => (int) $source['id'], 'line_type' => $lineType->value, 'amount' => $amount,
                'order_id' => $source['order_id'] ?? null] + $metadata;
            $hashLines[] = [
                'source_event_key' => $key,
                'line_type' => $lineType->value,
                'amount' => $amount,
            ];
        }

        // Consume carry-forward once.
        foreach ($carries as $carry) {
            $amount = $carry->balanceToCarry();
            $key = SourceEventKeyBuilder::forCarryForward($data->tenantId, (int) $carry->id);
            if (! $this->lines->existsForSourceKey($data->tenantId, $key)) {
                $this->writeLine(
                    statement: $statement,
                    data: $data,
                    amount: $amount,
                    lineType: SettlementLineType::CARRY_FORWARD,
                    sourceEventKey: $key,
                    sourceKind: 'carry_forward',
                    sourceId: (int) $carry->id,
                    effectiveAt: $carry->closed_at->toIso8601String(),
                );
                $net = SettlementMath::add($net, $amount);
                $sourceManifest[] = ['source_event_key' => $key, 'source_type' => 'carry_forward',
                    'source_id' => (int) $carry->id, 'line_type' => SettlementLineType::CARRY_FORWARD->value,
                    'amount' => $amount, 'order_id' => null];
                $hashLines[] = [
                    'source_event_key' => $key,
                    'line_type' => SettlementLineType::CARRY_FORWARD->value,
                    'amount' => $amount,
                ];
            }
        }

        $hash = SourceEventKeyBuilder::calculationHash($hashLines);
        $statement->gross_amount = $gross;
        $statement->commission_amount = $commissionDeduction;
        $statement->net_amount = $net;
        $statement->calculation_hash = $hash;
        $statement->settings_snapshot = ($terms ?? []) + ['source_manifest_required' => true];
        if ($terms !== null) {
            $statement->settings_snapshot = $statement->settings_snapshot + [
                'period' => ['start' => $data->period->start, 'end' => $data->period->end, 'timezone' => $terms['timezone']],
            ];
        }
        // The carried balance is part of the immutable financial header and
        // must be decided before the first close, within this transaction.
        $this->maybeRecordCarryForward($statement, $terms['minimum_payout_amount'] ?? '0.00');
        $statement->closed_at = now();
        $statement->status = SettlementStatus::CLOSED;
        $statement->save();

        $settled = $this->commission->markSettled(
            $data->tenantId,
            $data->vendorId,
            $data->currencyId,
            $commissionIds,
        );
        if ($settled !== count($commissionIds)) {
            throw new \DomainException('The accepted commission sources changed before statement close.');
        }

        // Below-minimum / negative balance: record a carry-forward for the
        // next settlement and create no payout (REQ-058-008).
        $this->reconciliation->recordGenerated($statement, $sourceManifest);

        return $hasActivity
            ? SettlementGenerationResult::created($statement->fresh())
            : SettlementGenerationResult::zero($statement->fresh());

    }

    /**
     * BE-4: orders whose delivered or completed date is inside the tenant's
     * payout hold window, measured against the statement's period end. The
     * anchor is the latest `delivered` order-status-history entry, falling
     * back to `settlement_completed_at`; an order with neither anchor is not
     * held (its credits simply became available late).
     *
     * @param  array<int, array<string, mixed>>  $sources
     * @return list<int>
     */
    private function payoutHeldOrderIds(SettlementGenerationData $data, array $sources): array
    {
        $holdDays = $this->payoutHold->holdDays($data->tenantId);
        if ($holdDays <= 0) {
            return [];
        }

        $orderIds = array_values(array_unique(array_filter(array_map(
            static fn ($source) => isset($source['order_id']) ? (int) $source['order_id'] : null,
            $sources,
        ))));
        if ($orderIds === []) {
            return [];
        }

        $cutoff = CarbonImmutable::parse($data->period->end, 'UTC')->subDays($holdDays);
        $held = [];

        foreach (array_chunk($orderIds, 200) as $chunk) {
            $delivered = DB::table('order_status_history as h')
                ->whereIn('h.order_id', $chunk)
                ->where('h.tenant_id', $data->tenantId)
                ->where('h.to_status', 'delivered')
                ->groupBy('h.order_id')
                ->selectRaw('h.order_id, MAX(h.created_at) as delivered_at')
                ->pluck('delivered_at', 'h.order_id');
            $completed = DB::table('orders as o')
                ->whereIn('o.id', $chunk)
                ->where('o.tenant_id', $data->tenantId)
                ->whereNotNull('o.settlement_completed_at')
                ->pluck('o.settlement_completed_at', 'o.id');

            foreach ($chunk as $orderId) {
                $anchor = $delivered->get($orderId) ?? $completed->get($orderId);
                if ($anchor !== null && CarbonImmutable::parse($anchor, 'UTC')->gt($cutoff)) {
                    $held[] = $orderId;
                }
            }
        }

        return $held;
    }

    /**
     * BE-4: one `refund_shipping` debit per succeeded vendor-fulfilled refund
     * with a positive shipping amount whose settlement clock (settled_at,
     * falling back to updated_at like the reports) falls inside the period.
     * Deduplicated against already-posted lines by source event key, exactly
     * like every other once-only settlement source.
     *
     * @return list<array<string, mixed>>
     */
    private function shippingRefundSources(SettlementGenerationData $data): array
    {
        $from = CarbonImmutable::parse($data->period->start, 'UTC')->format('Y-m-d H:i:s');
        $to = CarbonImmutable::parse($data->period->end, 'UTC')->format('Y-m-d H:i:s');

        $rows = DB::table('refunds as r')
            ->join('orders as o', fn ($join) => $join->on('o.id', '=', 'r.order_id')->on('o.tenant_id', '=', 'r.tenant_id'))
            ->where('r.tenant_id', $data->tenantId)
            ->where('r.currency_id', $data->currencyId)
            ->where('r.status', RefundStatus::SUCCEEDED->value)
            ->where('o.vendor_id', $data->vendorId)
            ->where('r.shipping_amount', '>', 0)
            ->whereRaw('COALESCE(r.settled_at, r.updated_at) >= ?', [$from])
            ->whereRaw('COALESCE(r.settled_at, r.updated_at) < ?', [$to])
            ->get(['r.id', 'r.order_id', 'r.shipping_amount', DB::raw('COALESCE(r.settled_at, r.updated_at) as effective_at')]);

        $sources = [];

        foreach ($rows as $row) {
            $key = SourceEventKeyBuilder::forFinancialSource($data->tenantId, 'refund_shipping', (int) $row->id);
            if ($this->lines->existsForSourceKey($data->tenantId, $key)) {
                continue;
            }

            $sources[] = [
                'id' => (int) $row->id,
                'kind' => 'refund_shipping',
                'amount' => bcsub('0', SettlementMath::normalizeScale((string) $row->shipping_amount), 2),
                'key' => $key,
                'effective_at' => CarbonImmutable::parse($row->effective_at, 'UTC')->toIso8601String(),
                'order_id' => (int) $row->order_id,
                'refund_id' => (int) $row->id,
            ];
        }

        return $sources;
    }

    /** @return iterable<array{string, string}> */
    private function sourceWindows(SettlementGenerationData $data): iterable
    {
        $start = null;
        $end = null;
        $closed = $this->settlements->earlierClosedPeriods($data->tenantId, $data->vendorId, $data->currencyId, $data->period->start);
        foreach ($closed as $period) {
            $periodStart = $period->getRawOriginal('period_start');
            $periodEnd = $period->getRawOriginal('period_end');
            if ($end !== null && $periodStart > $end) {
                yield [$start, $end];
                $start = null;
            }
            $start ??= $periodStart;
            $end = $end === null || $periodEnd > $end ? $periodEnd : $end;
        }

        // Merge adjacent closed periods into one read and keep open gaps out
        // of the current statement, even during an out-of-order manual close.
        $requestedStart = CarbonImmutable::parse($data->period->start, 'UTC')->utc()->format('Y-m-d H:i:s');
        if ($end !== null && $end < $requestedStart) {
            yield [$start, $end];
            $start = null;
        }
        yield [$start ?? $requestedStart, $data->period->end];
    }

    private function unacceptedSources(SettlementGenerationData $data, array $sources): array
    {
        $keys = [];
        foreach ($sources as $index => $source) {
            $key = SourceEventKeyBuilder::forFinancialSource($data->tenantId, $source['kind'], $source['id']);
            $sources[$index]['key'] = $key;
            $keys[] = $key;
            if ($source['kind'] === 'commission_reversal') {
                $keys[] = SourceEventKeyBuilder::forAdjustment($data->tenantId, $source['id']);
            }
        }
        $accepted = $this->lines->acceptedSources($data->tenantId, $keys);

        return array_values(array_filter($sources, static function (array $source) use ($accepted, $data): bool {
            $previous = $accepted[$source['key']] ?? null;
            if ($previous === null && $source['kind'] === 'commission_reversal') {
                // Older statements used one namespace for both manual and
                // automatic adjustments. Already closed history needs review,
                // rather than booking the same adjustment under a new key.
                $previous = $accepted[SourceEventKeyBuilder::forAdjustment($data->tenantId, $source['id'])] ?? null;
            }
            if ($previous === null) {
                return true;
            }
            if ((int) $previous->vendor_id !== $data->vendorId || (int) $previous->currency_id !== $data->currencyId
                || (int) $previous->source_id !== $source['id']) {
                throw new \DomainException('A prior statement has an incompatible source identity; finance review is required.');
            }
            if ($previous->source_type !== 'adjustment' && ($previous->source_type !== $source['kind']
                || SettlementMath::cmp((string) $previous->amount, $source['amount']) !== 0)) {
                throw new \DomainException('A prior statement has an incompatible source amount or type; finance review is required.');
            }
            if ($source['kind'] === 'commission') {
                // An unsettled original would also reissue its sale credit.
                throw new \DomainException('A prior statement already contains this unsettled original fee; finance review is required.');
            }

            return false;
        }));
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
        ?array $metadata = null,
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
            'description' => match ($sourceKind) {
                'coupon_funding' => __('settlementpayout::app.line-type.coupon-funding'),
                'coupon_funding_reversal' => __('settlementpayout::app.line-type.coupon-funding-reversal'),
                'price_list_funding' => __('settlementpayout::app.line-type.price-list-funding'),
                'price_list_funding_reversal' => __('settlementpayout::app.line-type.price-list-funding-reversal'),
                default => $lineType->label(),
            },
            'metadata' => $metadata,
        ]);
        $line->save();

        return $line;
    }

    /**
     * If the closed net is negative or below the relationship minimum, record
     * a signed carry-forward line that the next settlement consumes once.
     */
    private function maybeRecordCarryForward(Settlement $statement, string $minimum): void
    {
        $needsCarry = SettlementMath::isNegative($statement->net_amount)
            || SettlementMath::cmp($statement->net_amount, $minimum) < 0;

        if (! $needsCarry || SettlementMath::isZero($statement->net_amount)) {
            return;
        }

        $statement->carry_forward_amount = SettlementMath::normalizeScale($statement->net_amount);
        $statement->save();
        // The balance is not another financial effect on this statement. Its
        // one incoming line is created only when a later period consumes it.
    }

    /**
     * @return array<string, mixed>|null
     */
    private function snapshotSettings(?TenantVendorSettlementSetting $setting): ?array
    {
        if ($setting === null) {
            return null;
        }

        return [
            'cadence' => $setting->cadence?->value,
            'closing_day' => $setting->closing_day,
            'timezone' => $setting->timezone,
            'payout_delay_days' => $setting->payout_delay_days,
            'minimum_payout_amount' => (string) $setting->minimum_payout_amount,
            'currency_id' => $setting->currency_id,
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
