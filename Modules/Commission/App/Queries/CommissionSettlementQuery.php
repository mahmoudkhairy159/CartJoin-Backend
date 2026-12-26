<?php

declare(strict_types=1);

namespace Modules\Commission\App\Queries;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Modules\Commission\App\Contracts\CommissionSettlementReviewReadInterface;
use Modules\Commission\App\DTOs\SettlementSourceSelection;
use Modules\Commission\App\Enums\CommissionAdjustmentType;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Commission\App\Exceptions\CommissionSettlementSourceHold;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Commission\App\Repositories\CommissionAdjustmentRepository;
use Modules\Commission\App\Repositories\OrderItemCommissionRepository;
use Modules\Commission\App\Support\CommissionMath;
use Modules\Commission\App\Support\RecognizedCommission;
use Modules\Commission\App\Support\SettlementSourceWindow;
use Modules\Payment\App\Contracts\MerchantFundingReadInterface;
use Modules\Refund\App\Contracts\RefundCommissionClawbackReplayInterface;
use Modules\Refund\App\Contracts\SettledRefundLinesReadInterface;

/**
 * Pure-read settlement aggregation. Computes net commission at read time:
 *
 *   Recognized original fees + proven automatic fee reversals; signed manual vendor effects stay separate.
 *
 * Nothing denormalized, nothing cached, nothing rewritten.
 */
final class CommissionSettlementQuery implements CommissionSettlementReviewReadInterface
{
    public function __construct(
        private readonly OrderItemCommissionRepository $commissionRepository,
        private readonly CommissionAdjustmentRepository $adjustmentRepository,
        private readonly SettledRefundLinesReadInterface $refunds,
        private readonly RefundCommissionClawbackReplayInterface $replay,
        private readonly MerchantFundingReadInterface $funding,
        private readonly TenantContextInterface $tenantContext,
    ) {}

    /**
     * @return array{gross_commission: string, adjustments: string, net_commission: ?string, commission_count: int, adjustment_count: int, manual_vendor_adjustments: string, manual_vendor_adjustment_count: int, unknown_automatic_adjustment_count: int, complete: bool}
     */
    public function totals(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): array
    {
        $originals = RecognizedCommission::query($this->commissionRepository->forSettlement($tenantId, $vendorId, $currencyId, $from, $to))->get();
        $commissionSum = '0.00';
        foreach ($originals as $original) {
            $commissionSum = bcadd($commissionSum, (string) $original->commission_amount, 2);
        }
        $adjustments = $this->adjustmentRepository->forSettlement($tenantId, $vendorId, $currencyId, $from, $to)->get();
        $proofs = $this->recognizedAdjustmentProofs($adjustments, $tenantId, $vendorId, $currencyId);
        $automatic = '0.00';
        $automaticCount = 0;
        $manual = '0.00';
        $manualCount = 0;
        $unknown = 0;
        foreach ($adjustments as $a) {
            if ($this->isAutomatic($a)) {
                if (! RecognizedCommission::adjustmentOriginal($a)) {
                    continue;
                }
                if (! isset($proofs[$a->id]) || bccomp((string) $a->amount, '0', 2) >= 0) {
                    $unknown++;

                    continue;
                }
                $automatic = bcadd($automatic, (string) $a->amount, 2);
                $automaticCount++;
            } else {
                $manual = bcadd($manual, (string) $a->amount, 2);
                $manualCount++;
            }
        }

        return ['gross_commission' => $commissionSum, 'adjustments' => $automatic, 'net_commission' => $unknown ? null : bcadd($commissionSum, $automatic, 2),
            'commission_count' => $originals->count(), 'adjustment_count' => $automaticCount, 'manual_vendor_adjustments' => $manual,
            'manual_vendor_adjustment_count' => $manualCount, 'unknown_automatic_adjustment_count' => $unknown, 'complete' => $unknown === 0];
    }

    /**
     * Transition only the original fees accepted by this statement.
     *
     * @return int Rows transitioned.
     */
    public function markSettled(int $tenantId, int $vendorId, int $currencyId, array $commissionIds): int
    {
        return RecognizedCommission::query($this->commissionRepository->whereOwnedByVendor($vendorId, $tenantId))
            ->where('currency_id', $currencyId)->whereIntegerInRaw('id', $commissionIds)
            ->whereIn('status', [CommissionStatus::AVAILABLE->value, CommissionStatus::REVERSED->value])->whereNull('settled_at')
            ->update([
                'status' => CommissionStatus::SETTLED->value,
                'settled_at' => now(),
            ]);
    }

    public function hasFundedCaptureFailures(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): bool
    {
        return $this->fundedCaptureHold($tenantId, $vendorId, $currencyId, $from, $to) !== null;
    }

    public function fundedCaptureHold(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): ?CommissionSettlementSourceHold
    {
        $this->assertReviewScope($tenantId);
        [$start, $end] = SettlementSourceWindow::normalize($from, $to);
        $start = CarbonImmutable::parse($start, 'UTC');
        $endTime = CarbonImmutable::parse($end, 'UTC');
        $asOf = CarbonImmutable::now('UTC');
        $candidates = $this->commissionRepository->unresolvedCaptureCandidates($tenantId, $vendorId, $currencyId, $end);
        foreach ($candidates->chunk(200) as $batch) {
            $orderIds = $batch->map(fn ($row): int => (int) $row->order_id)->unique()->values()->all();
            $funding = $this->funding->forOrders($tenantId, $orderIds, $asOf);
            foreach ($batch as $row) {
                $receipt = $funding[$row->order_id] ?? null;
                if (($receipt['state'] ?? null) !== 'observed' || empty($receipt['occurred_at'])) {
                    continue;
                }
                $readyAt = max(CarbonImmutable::parse($row->failed_at, 'UTC'), CarbonImmutable::parse($receipt['occurred_at'], 'UTC'));
                if ($readyAt->gte($start) && $readyAt->lt($endTime)) {
                    return CommissionSettlementSourceHold::fundedCapture((int) $row->failure_id, (int) $row->order_id, (int) $row->order_item_id);
                }
            }
        }

        return null;
    }

    public function hasRepairedCapture(int $tenantId, int $vendorId, int $currencyId, int $orderId, int $orderItemId): bool
    {
        $this->assertReviewScope($tenantId);

        return $this->commissionRepository->hasRepairedCapture($tenantId, $vendorId, $currencyId, $orderId, $orderItemId);
    }

    public function hasProvenFeeReversal(int $tenantId, int $vendorId, int $currencyId, int $sourceId): bool
    {
        $this->assertReviewScope($tenantId);
        // A true refund clock can put a repaired source outside its original diagnostic window.
        $reversals = $this->adjustmentRepository->forSettlement($tenantId, $vendorId, $currencyId, '1000-01-01', '9999-01-01')
            ->whereKey($sourceId)->get();
        $row = $reversals->first();

        return $row !== null && bccomp((string) $row->amount, '0.00', 2) < 0
            && isset($this->recognizedAdjustmentProofs($reversals, $tenantId, $vendorId, $currencyId)[$sourceId]);
    }

    public function subsidyReviewPage(int $afterId, int $limit): array
    {
        abort_unless($this->tenantContext->id() === null, 404);

        return $this->commissionRepository->subsidyReviewPage($afterId, max(1, min(200, $limit)));
    }

    public function hasClearedSubsidyReview(int $tenantId, int $vendorId, int $currencyId, int $sourceId): bool
    {
        $this->assertReviewScope($tenantId);

        return $this->commissionRepository->hasClearedSubsidyReview($tenantId, $vendorId, $currencyId, $sourceId);
    }

    private function assertReviewScope(int $tenantId): void
    {
        abort_unless($tenantId > 0 && ($this->tenantContext->id() === null || $this->tenantContext->id() === $tenantId), 404);
    }

    /**
     * Enumerate eligible commission + adjustment source rows for a settlement
     * window. Each entry is a stable sanitized shape; settled commissions are
     * excluded so a window cannot be settled twice.
     *
     * @return list<array{id: int, kind: string, amount: string, effective_at: string, order_id: ?int, order_item_id?: ?int, refund_id?: ?int, commission_id?: ?int, source_settlement_id?: ?int}>
     */
    public function sources(int $tenantId, int $vendorId, int $currencyId, string $from, string $to, bool $replayMissingReversals = false, ?SettlementSourceSelection $selection = null): array
    {
        $commissions = RecognizedCommission::query($this->commissionRepository->forSettlement($tenantId, $vendorId, $currencyId, $from, $to))
            ->whereIn('status', [CommissionStatus::AVAILABLE->value, CommissionStatus::REVERSED->value])->whereNull('settled_at')->get();
        $originalItemIds = $commissions->pluck('order_item_id')->map(fn ($id) => (int) $id)->all();
        $this->guardUnprovenRefundOwnership($tenantId, $vendorId, $currencyId, $from, $to, $originalItemIds);
        $refunds = collect($this->refunds->forVendor($tenantId, $vendorId, $currencyId, $from, $to, $selection?->postedRefundItems))->keyBy('id');
        foreach (array_chunk($originalItemIds, 200) as $ids) {
            foreach ($this->refunds->forOrderItems($tenantId, $vendorId, $currencyId, $ids) as $row) {
                $refunds->put($row['id'], $row);
            }
        }
        $originals = [];
        foreach (array_chunk($refunds->pluck('order_item_id')->unique()->all(), 200) as $ids) {
            foreach ($this->commissionRepository->whereOwnedByVendor($vendorId, $tenantId)
                ->where('currency_id', $currencyId)->whereIntegerInRaw('order_item_id', $ids)->get() as $row) {
                if ($this->originalRecognized($row)) {
                    $originals[$row->order_item_id] = $row;
                }
            }
        }
        if ($replayMissingReversals) {
            $this->replayMissingReversals($tenantId, $vendorId, $currencyId, $refunds, $originals, $to);
        }
        $adjustments = $this->adjustmentRepository->forSettlement($tenantId, $vendorId, $currencyId, $from, $to)
            ->when($selection !== null, fn ($query) => $query->whereNotIn('commission_adjustments.id', $selection->postedAdjustments))->get();
        $proofs = $this->recognizedAdjustmentProofs($adjustments, $tenantId, $vendorId, $currencyId);
        $sources = [];
        foreach ($commissions as $c) {
            $date = ($c->available_at ?? $c->created_at)->copy()->utc()->format('Y-m-d\TH:i:s.uP');
            $references = ['effective_at' => $date, 'order_id' => (int) $c->order_id, 'order_item_id' => (int) $c->order_item_id, 'commission_id' => (int) $c->id];
            $sources[] = ['id' => (int) $c->id, 'kind' => 'sale', 'amount' => CommissionMath::normalizeScale((string) $c->gross_amount)] + $references;
            $sources[] = ['id' => (int) $c->id, 'kind' => 'commission', 'amount' => bcsub('0', (string) $c->commission_amount, 2)] + $references;
            foreach ($this->fundingComponents($c) as $kind => $funding) {
                $sources[] = ['id' => (int) $c->id, 'kind' => $kind, 'amount' => $funding] + $references;
            }
        }
        foreach ($adjustments as $a) {
            $reversal = $this->isAutomatic($a);
            if ($reversal && ! RecognizedCommission::adjustmentOriginal($a)) {
                continue;
            }
            if ($reversal && (! isset($proofs[$a->id]) || bccomp((string) $a->amount, '0', 2) >= 0)) {
                throw CommissionSettlementSourceHold::unprovenReversal((int) $a->id, $a->order_id === null ? null : (int) $a->order_id,
                    $a->order_item_id === null ? null : (int) $a->order_item_id);
            }
            $sources[] = ['id' => (int) $a->id, 'kind' => $reversal ? 'commission_reversal' : 'manual_adjustment',
                'amount' => $reversal ? bcsub('0', (string) $a->amount, 2) : CommissionMath::normalizeScale((string) $a->amount),
                'effective_at' => CarbonImmutable::parse($a->source_effective_at, 'UTC')->format('Y-m-d\TH:i:s.uP'), 'order_id' => $a->order_id === null ? null : (int) $a->order_id,
                'order_item_id' => $a->order_item_id === null ? null : (int) $a->order_item_id,
                'refund_id' => $a->refund_id === null ? null : (int) $a->refund_id,
                'commission_id' => $a->order_item_commission_id === null ? null : (int) $a->order_item_commission_id,
                'source_settlement_id' => $a->source_settlement_id === null ? null : (int) $a->source_settlement_id];
        }
        $fundingReversals = $this->fundingReversals($tenantId, $vendorId, $currencyId, $originals);
        foreach ($refunds as $refund) {
            $original = $originals[$refund['order_item_id']] ?? null;
            if ($original === null) {
                continue;
            }
            $effective = CarbonImmutable::parse($refund['settled_at'], 'UTC');
            if ($original->available_at !== null && $original->available_at->gt($effective)) {
                $effective = CarbonImmutable::instance($original->available_at);
            }
            if ($effective->lt(CarbonImmutable::parse($from, 'UTC')) || $effective->gte(CarbonImmutable::parse($to, 'UTC'))) {
                continue;
            }
            $references = ['effective_at' => $effective->format('Y-m-d\TH:i:s.uP'), 'order_id' => $refund['order_id'],
                'order_item_id' => $refund['order_item_id'], 'refund_id' => $refund['refund_id'], 'commission_id' => (int) $original->id];
            $sources[] = ['id' => $refund['id'], 'kind' => 'refund', 'amount' => bcsub('0', $refund['gross_amount'], 2)] + $references;
            foreach ($fundingReversals[$refund['id']] ?? [] as $kind => $funding) {
                if (bccomp($funding, '0', 2) > 0) {
                    $sources[] = ['id' => $refund['id'], 'kind' => $kind.'_reversal', 'amount' => bcsub('0', $funding, 2)] + $references;
                }
            }
        }

        return $sources;
    }

    private function replayMissingReversals(int $tenantId, int $vendorId, int $currencyId, Collection $refunds, array $originals, string $to): void
    {
        $cutoff = CarbonImmutable::parse($to, 'UTC');
        $candidates = $refunds->filter(function (array $refund) use ($originals, $cutoff): bool {
            $original = $originals[$refund['order_item_id']] ?? null;

            return $original !== null && bccomp($original->commission_amount, '0.00', 2) > 0
                && CarbonImmutable::parse($refund['settled_at'], 'UTC')->lt($cutoff);
        });
        foreach ($candidates->chunk(200) as $batch) {
            // Closing already holds the tenant lock. Replay only missing fee
            // references, never the full history for already posted refunds.
            $recorded = $this->adjustmentRepository->recordedRefunds($tenantId, $vendorId, $currencyId, $batch->pluck('refund_id')->unique()->all());
            $missing = $batch->reject(fn (array $row): bool => isset($recorded[$row['refund_id'].':'.$row['order_item_id']]));
            if ($missing->isNotEmpty()) {
                $this->replay->replayForOrderItems($tenantId, $missing->pluck('order_item_id')->unique()->all(), $missing->pluck('refund_id')->unique()->all());
            }
        }
    }

    /** @param array<int, OrderItemCommission> $originals */
    private function fundingReversals(int $tenantId, int $vendorId, int $currencyId, array $originals): array
    {
        $fundedItems = array_keys(array_filter($originals, fn (OrderItemCommission $original): bool => $this->originalRecognized($original)
            && $this->fundingComponents($original) !== []));
        $reversals = [];
        foreach (array_chunk($fundedItems, 200) as $ids) {
            // Read prior periods too, so successive partial refunds release
            // the precise funding balance with stable per-refund rounding.
            // Subsidy line identities predate the fee chronology change. Keep
            // their original tie-break so historical rounding cents never move.
            $history = collect($this->refunds->forOrderItems($tenantId, $vendorId, $currencyId, $ids))
                ->sortBy([['settled_at', 'asc'], ['id', 'asc']])->groupBy('order_item_id');
            foreach ($history as $itemId => $refunds) {
                $original = $originals[$itemId];
                $paid = (string) $original->gross_amount;
                $components = $this->fundingComponents($original);
                $refundTotal = '0.00';
                $fundingTotals = array_fill_keys(array_keys($components), '0.00');
                foreach ($refunds as $refund) {
                    $refundTotal = bcadd($refundTotal, $refund['gross_amount'], 2);
                    foreach ($components as $kind => $funding) {
                        $next = bccomp($refundTotal, $paid, 2) >= 0
                            ? $funding
                            : bcdiv(bcmul($refundTotal, $funding, 4), $paid, 2);
                        $reversals[$refund['id']][$kind] = bcsub($next, $fundingTotals[$kind], 2);
                        $fundingTotals[$kind] = $next;
                    }
                }
            }
        }

        return $reversals;
    }

    private function fundingComponents(OrderItemCommission $commission): array
    {
        return array_filter([
            'coupon_funding' => (string) ($commission->base_components['tenant_coupon_funding'] ?? '0.00'),
            'price_list_funding' => (string) ($commission->base_components['tenant_price_list_funding'] ?? '0.00'),
        ], static fn (string $amount): bool => bccomp($amount, '0.00', 2) > 0);
    }

    private function guardUnprovenRefundOwnership(int $tenantId, int $vendorId, int $currencyId, string $from, string $to, array $newlyRecognizedItems): void
    {
        // Commission owns the selected vendor's original references; Refund owns
        // settlement and frozen-item ownership proof. No mutable catalog inference.
        $originalItems = RecognizedCommission::query($this->commissionRepository->whereOwnedByVendor($vendorId, $tenantId)
            ->where('currency_id', $currencyId))->select('order_item_id')->toBase();
        $hold = $this->refunds->firstUnprovenOwner($tenantId, $vendorId, $currencyId, $originalItems, $from, $to);
        if ($hold !== null) {
            throw CommissionSettlementSourceHold::unprovenOwnership($hold['id'], $hold['order_id'], $hold['order_item_id']);
        }
        foreach (array_chunk(array_values(array_unique($newlyRecognizedItems)), 200) as $ids) {
            $hold = $this->refunds->firstUnprovenOwner($tenantId, $vendorId, $currencyId, $ids);
            if ($hold !== null) {
                throw CommissionSettlementSourceHold::unprovenOwnership($hold['id'], $hold['order_id'], $hold['order_item_id']);
            }
        }
    }

    private function isAutomatic($row): bool
    {
        return in_array($row->type, [CommissionAdjustmentType::REFUND, CommissionAdjustmentType::RETURN], true);
    }

    private function originalRecognized(OrderItemCommission $row): bool
    {
        return in_array($row->status, [CommissionStatus::AVAILABLE, CommissionStatus::SETTLED], true)
            || ($row->status === CommissionStatus::REVERSED && ($row->available_at !== null || $row->settled_at !== null));
    }

    public function recordSummary(OrderItemCommission $commission): array
    {
        return $this->recordSummaries(collect([$commission]))[$commission->id];
    }

    /** @param Collection<int, OrderItemCommission> $commissions */
    public function recordSummaries(Collection $commissions): array
    {
        $summaries = [];
        $tenant = app(TenantContextInterface::class)->id();
        $groups = $commissions->groupBy(static fn ($row) => $row->tenant_id.':'.$row->vendor_id.':'.$row->currency_id);
        foreach ($groups as $group) {
            $first = $group->first();
            $tenantId = (int) $first->tenant_id;
            abort_if($tenant !== null && $tenant !== $tenantId, 404);
            $vendorId = (int) $first->vendor_id;
            $currencyId = (int) $first->currency_id;
            $rows = $this->adjustmentRepository->forSettlement($tenantId, $vendorId, $currencyId, '1000-01-01', '9999-01-01')
                ->whereIn('commission_adjustments.order_item_commission_id', $group->pluck('id'))->get();
            $proofs = $this->recognizedAdjustmentProofs($rows, $tenantId, $vendorId, $currencyId, false);
            $byCommission = $rows->groupBy('order_item_commission_id');
            foreach ($group as $entry) {
                $summaries[$entry->id] = $this->summarizeFee($entry, $byCommission->get($entry->id, []), $proofs);
            }
        }

        return $summaries;
    }

    private function summarizeFee(OrderItemCommission $commission, iterable $rows, array $proofs): array
    {
        $fee = (string) $commission->commission_amount;
        $manual = '0.00';
        $unknown = 0;
        foreach ($rows as $row) {
            if ($this->isAutomatic($row)) {
                if (! isset($proofs[$row->id]) || bccomp((string) $row->amount, '0', 2) >= 0) {
                    $unknown++;

                    continue;
                }
                $fee = bcadd($fee, (string) $row->amount, 2);
            } else {
                $manual = bcadd($manual, (string) $row->amount, 2);
            }
        }

        return ['net_after_adjustments' => $unknown ? null : $fee, 'manual_vendor_adjustments' => $manual, 'complete' => $unknown === 0];
    }

    public function recognizedAdjustmentProofs($rows, int $tenant, int $vendor, int $currency, bool $requireRecognized = true): array
    {
        $automatic = $rows->filter(fn ($row) => $this->isAutomatic($row) && $row->original_id !== null && (! $requireRecognized || RecognizedCommission::adjustmentOriginal($row)));
        $proof = [];
        foreach ($automatic->chunk(200) as $chunk) {
            $refs = $chunk->filter(fn ($a) => $a->refund_id !== null && $a->order_item_id !== null)->map(fn ($a) => ['refund_id' => (int) $a->refund_id, 'order_item_id' => (int) $a->order_item_id])->values()->all();
            $refunds = collect($this->refunds->forOriginalItems($tenant, $vendor, $currency, $refs))->keyBy(fn ($r) => $r['refund_id'].':'.$r['order_item_id']);
            foreach ($chunk as $a) {
                $match = $refunds->get($a->refund_id.':'.$a->order_item_id);
                if ($match !== null && $match['order_id'] === (int) $a->order_id
                    && ($a->fee_effective_at === null || CarbonImmutable::parse($a->fee_effective_at, 'UTC')->eq(CarbonImmutable::parse($match['settled_at'], 'UTC')))) {
                    $proof[$a->id] = true;
                }
            }
        }

        return $proof;
    }
}
