<?php

declare(strict_types=1);

namespace Modules\Commission\App\Queries;

use Carbon\CarbonImmutable;
use Modules\Commission\App\Enums\CommissionAdjustmentType;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Commission\App\Repositories\CommissionAdjustmentRepository;
use Modules\Commission\App\Repositories\OrderItemCommissionRepository;
use Modules\Commission\App\Support\CommissionMath;
use Modules\Commission\App\Support\RecognizedCommission;
use Modules\Refund\App\Contracts\SettledRefundLinesReadInterface;

/**
 * Pure-read settlement aggregation. Computes net commission at read time:
 *
 *   Recognized original fees + proven automatic fee reversals; signed manual vendor effects stay separate.
 *
 * Nothing denormalized, nothing cached, nothing rewritten.
 */
final class CommissionSettlementQuery
{
    public function __construct(
        private readonly OrderItemCommissionRepository $commissionRepository,
        private readonly CommissionAdjustmentRepository $adjustmentRepository,
        private readonly SettledRefundLinesReadInterface $refunds,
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
        $proofs = $this->automaticProofs($adjustments, $tenantId, $vendorId, $currencyId);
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
     * Transition all `available` commissions in the window to
     * `settled`, stamping `settled_at`. Idempotent — a settled row is skipped.
     *
     * @return int Rows transitioned.
     */
    public function markSettled(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): int
    {
        return RecognizedCommission::query($this->commissionRepository->forSettlement($tenantId, $vendorId, $currencyId, $from, $to))
            ->whereIn('status', [CommissionStatus::AVAILABLE->value, CommissionStatus::REVERSED->value])->whereNull('settled_at')
            ->update([
                'status' => CommissionStatus::SETTLED->value,
                'settled_at' => now(),
            ]);
    }

    /**
     * Enumerate eligible commission + adjustment source rows for a settlement
     * window. Each entry is a stable sanitized shape; settled commissions are
     * excluded so a window cannot be settled twice.
     *
     * @return list<array{id: int, kind: string, amount: string, effective_at: string, order_id: ?int}>
     */
    public function sources(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): array
    {
        $commissions = RecognizedCommission::query($this->commissionRepository->forSettlement($tenantId, $vendorId, $currencyId, $from, $to))
            ->whereIn('status', [CommissionStatus::AVAILABLE->value, CommissionStatus::REVERSED->value])->whereNull('settled_at')->get();
        $adjustments = $this->adjustmentRepository->forSettlement($tenantId, $vendorId, $currencyId, $from, $to)
            ->get();
        $proofs = $this->automaticProofs($adjustments, $tenantId, $vendorId, $currencyId);
        $this->guardUnprovenRefundOwnership($tenantId, $vendorId, $currencyId, $from, $to, $commissions->pluck('order_item_id')->map(fn ($id) => (int) $id)->all());
        $sources = [];
        foreach ($commissions as $c) {
            $date = ($c->available_at ?? $c->created_at)->copy()->utc()->format('Y-m-d\TH:i:s.uP');
            $sources[] = ['id' => (int) $c->id, 'kind' => 'sale', 'amount' => CommissionMath::normalizeScale((string) $c->gross_amount), 'effective_at' => $date, 'order_id' => (int) $c->order_id];
            $sources[] = ['id' => (int) $c->id, 'kind' => 'commission', 'amount' => bcsub('0', (string) $c->commission_amount, 2), 'effective_at' => $date, 'order_id' => (int) $c->order_id];
            foreach ($this->fundingComponents($c) as $kind => $funding) {
                $sources[] = ['id' => (int) $c->id, 'kind' => $kind, 'amount' => $funding,
                    'effective_at' => $date, 'order_id' => (int) $c->order_id];
            }
        }
        foreach ($adjustments as $a) {
            $reversal = $this->isAutomatic($a);
            if ($reversal && ! RecognizedCommission::adjustmentOriginal($a)) {
                continue;
            }
            if ($reversal && (! isset($proofs[$a->id]) || bccomp((string) $a->amount, '0', 2) >= 0)) {
                throw new \DomainException('Automatic fee reversal lacks original succeeded refund proof.');
            }
            $sources[] = ['id' => (int) $a->id, 'kind' => $reversal ? 'commission_reversal' : 'manual_adjustment',
                'amount' => $reversal ? bcsub('0', (string) $a->amount, 2) : CommissionMath::normalizeScale((string) $a->amount),
                'effective_at' => CarbonImmutable::parse($a->source_effective_at, 'UTC')->format('Y-m-d\TH:i:s.uP'), 'order_id' => $a->order_id === null ? null : (int) $a->order_id];
        }
        $refunds = collect($this->refunds->forVendor($tenantId, $vendorId, $currencyId, $from, $to))->keyBy('id');
        foreach (array_chunk($commissions->pluck('order_item_id')->map(fn ($id) => (int) $id)->all(), 200) as $ids) {
            foreach ($this->refunds->forOrderItems($tenantId, $vendorId, $currencyId, $ids) as $row) {
                $refunds->put($row['id'], $row);
            }
        }
        $originals = [];
        foreach (array_chunk($refunds->pluck('order_item_id')->unique()->all(), 200) as $ids) {
            foreach (OrderItemCommission::where('tenant_id', $tenantId)->where('vendor_id', $vendorId)->where('currency_id', $currencyId)->whereIn('order_item_id', $ids)->get() as $row) {
                $originals[$row->order_item_id] = $row;
            }
        }
        $fundingReversals = $this->fundingReversals($tenantId, $vendorId, $currencyId, $originals);
        foreach ($refunds as $refund) {
            $original = $originals[$refund['order_item_id']] ?? null;
            if ($original === null || ! $this->originalRecognized($original)) {
                continue;
            }
            $effective = CarbonImmutable::parse($refund['settled_at'], 'UTC');
            if ($original->available_at !== null && $original->available_at->gt($effective)) {
                $effective = CarbonImmutable::instance($original->available_at);
            }
            if ($effective->lt(CarbonImmutable::parse($from, 'UTC')) || $effective->gte(CarbonImmutable::parse($to, 'UTC'))) {
                continue;
            }
            $sources[] = ['id' => $refund['id'], 'kind' => 'refund', 'amount' => bcsub('0', $refund['gross_amount'], 2),
                'effective_at' => $effective->format('Y-m-d\TH:i:s.uP'), 'order_id' => $refund['order_id']];
            foreach ($fundingReversals[$refund['id']] ?? [] as $kind => $funding) {
                if (bccomp($funding, '0', 2) > 0) {
                    $sources[] = ['id' => $refund['id'], 'kind' => $kind.'_reversal', 'amount' => bcsub('0', $funding, 2),
                        'effective_at' => $effective->format('Y-m-d\TH:i:s.uP'), 'order_id' => $refund['order_id']];
                }
            }
        }

        return $sources;
    }

    /** @param array<int, OrderItemCommission> $originals */
    private function fundingReversals(int $tenantId, int $vendorId, int $currencyId, array $originals): array
    {
        $fundedItems = array_keys(array_filter($originals, fn (OrderItemCommission $original): bool =>
            $this->originalRecognized($original)
            && $this->fundingComponents($original) !== []));
        $reversals = [];
        foreach (array_chunk($fundedItems, 200) as $ids) {
            // Read prior periods too, so successive partial refunds release
            // the precise funding balance with stable per-refund rounding.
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
        RecognizedCommission::query(OrderItemCommission::where('tenant_id', $tenantId)->where('vendor_id', $vendorId)->where('currency_id', $currencyId))
            ->chunkById(200, function ($rows) use ($tenantId, $vendorId, $currencyId, $from, $to): void {
                if ($this->refunds->hasUnprovenOwner($tenantId, $vendorId, $currencyId, $rows->pluck('order_item_id')->map(fn ($id) => (int) $id)->all(), $from, $to)) {
                    throw new \DomainException('Succeeded original refund has no proven frozen vendor ownership; review is required.');
                }
            });
        foreach (array_chunk(array_values(array_unique($newlyRecognizedItems)), 200) as $ids) {
            if ($this->refunds->hasUnprovenOwner($tenantId, $vendorId, $currencyId, $ids)) {
                throw new \DomainException('Delayed original recognition has a succeeded refund with unproven frozen ownership.');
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
        $rows = $this->adjustmentRepository->forSettlement((int) $commission->tenant_id, (int) $commission->vendor_id, (int) $commission->currency_id, '1000-01-01', '9999-01-01')
            ->where('commission_adjustments.order_item_commission_id', $commission->id)->get();
        $proofs = $this->automaticProofs($rows, (int) $commission->tenant_id, (int) $commission->vendor_id, (int) $commission->currency_id, false);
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

    private function automaticProofs($rows, int $tenant, int $vendor, int $currency, bool $requireRecognized = true): array
    {
        $automatic = $rows->filter(fn ($row) => $this->isAutomatic($row) && $row->original_id !== null && (! $requireRecognized || RecognizedCommission::adjustmentOriginal($row)));
        $proof = [];
        foreach ($automatic->chunk(200) as $chunk) {
            $refs = $chunk->filter(fn ($a) => $a->refund_id !== null && $a->order_item_id !== null)->map(fn ($a) => ['refund_id' => (int) $a->refund_id, 'order_item_id' => (int) $a->order_item_id])->values()->all();
            $refunds = collect($this->refunds->forOriginalItems($tenant, $vendor, $currency, $refs))->keyBy(fn ($r) => $r['refund_id'].':'.$r['order_item_id']);
            foreach ($chunk as $a) {
                $match = $refunds->get($a->refund_id.':'.$a->order_item_id);
                if ($match !== null && $match['order_id'] === (int) $a->order_id) {
                    $proof[$a->id] = true;
                }
            }
        }

        return $proof;
    }
}
