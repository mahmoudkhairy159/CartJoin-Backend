<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Services;

use Modules\FlashSale\App\Contracts\FlashSaleAllocationRepositoryInterface;
use Modules\FlashSale\App\Enums\FlashSaleAllocationStatus as AllocationStatus;
use Modules\Order\App\Contracts\PaidOrderItemBasisInterface;

final class FlashSaleCampaignReport
{
    public function __construct(
        private readonly FlashSaleAllocationRepositoryInterface $allocationsRepo,
        private PaidOrderItemBasisInterface $paidBasis) {}

    public function forCampaign(int $tenantId, int $campaignId, ?int $vendorId): array
    {
        [$enrollments, $allocations, $units, $refunds] = $this->allocationsRepo->campaignFacts($tenantId, $campaignId, $vendorId);

        $legacy = 0;
        $items = $enrollments->map(function (object $enrollment) use ($vendorId, $units, $refunds, &$legacy): array {
            $counts = $units->get($enrollment->id)?->pluck('units', 'status');
            $held = (int) ($counts[AllocationStatus::HELD->value] ?? 0);
            $accepted = (int) ($counts[AllocationStatus::COD_ACCEPTED->value] ?? 0);
            $paid = (int) ($counts[AllocationStatus::CAPTURED->value] ?? 0);
            $legacyCount = $vendorId === null ? max(0, (int) $enrollment->sold_count - $paid) : 0;
            $legacy += $legacyCount;

            return [
                'variant_id' => (int) $enrollment->variant_id,
                'stock_limit' => $enrollment->stock_limit === null ? null : (int) $enrollment->stock_limit,
                'held_units' => $held,
                'cod_accepted_units' => $accepted,
                'paid_units' => $paid,
                'legacy_counted_units' => $legacyCount,
                'released_units' => (int) ($counts[AllocationStatus::RELEASED->value] ?? 0),
                'refunded_units' => min($paid, (int) ($refunds[$enrollment->id] ?? 0)),
                'available_units' => $enrollment->stock_limit === null ? null : max(0, (int) $enrollment->stock_limit - (int) $enrollment->sold_count - $held - $accepted),
            ];
        });

        $totals = [];
        $unreconciled = 0;
        $allocations->where('a.status', AllocationStatus::CAPTURED->value)->select(['a.id', 'a.order_id', 'a.order_item_id', 'a.currency_id', 'a.discount_amount'])
            ->chunkById(200, function ($allocations) use ($tenantId, &$totals, &$unreconciled): void {
                foreach ($allocations->groupBy('order_id') as $orderId => $lines) {
                    try {
                        $basis = collect($this->paidBasis->forOrder($tenantId, (int) $orderId)->items)->keyBy('orderItemId');
                    } catch (\DomainException) {
                        $unreconciled += $lines->count();

                        continue;
                    }

                    foreach ($lines as $line) {
                        $item = $basis->get($line->order_item_id);
                        if (! $item || $line->currency_id === null || $line->discount_amount === null) {
                            $unreconciled++;

                            continue;
                        }
                        $currencyId = (int) $line->currency_id;
                        $totals[$currencyId] ??= ['currency_id' => $currencyId, 'promo_sales' => '0.00', 'discount_cost' => '0.00'];
                        $totals[$currencyId]['promo_sales'] = bcadd($totals[$currencyId]['promo_sales'], $item->paidGross, 2);
                        $totals[$currencyId]['discount_cost'] = bcadd($totals[$currencyId]['discount_cost'], (string) $line->discount_amount, 2);
                    }
                }
            }, 'a.id', 'id');

        return [
            'id' => $campaignId,
            'items' => $items->all(),
            'totals' => array_values($totals),
            'legacy_counted_units' => $legacy,
            'unreconciled_paid_lines' => $unreconciled,
        ];
    }
}
