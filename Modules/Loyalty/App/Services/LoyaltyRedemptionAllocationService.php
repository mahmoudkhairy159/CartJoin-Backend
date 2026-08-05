<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Modules\Loyalty\App\Contracts\LoyaltyAllocationInterface;
use Modules\Loyalty\App\Contracts\LoyaltyReservationRepositoryInterface;
use Modules\Loyalty\App\Models\OrderLoyaltyRedemptionAllocation;

/**
 * Read-only + publishing of order/item/vendor redemption allocations for
 * SettlementPayout. Also computes deterministic proportional allocations.
 */
final class LoyaltyRedemptionAllocationService implements LoyaltyAllocationInterface
{
    public function __construct(
        private LoyaltyReservationRepositoryInterface $reservations,
    ) {}

    public function forOrder(int $tenantId, int $orderId): array
    {
        return $this->reservations->findAllocationsForOrder($tenantId, $orderId)
            ->map(fn (OrderLoyaltyRedemptionAllocation $a) => [
                'order_item_id' => (int) $a->order_item_id,
                'vendor_id' => $a->vendor_id !== null ? (int) $a->vendor_id : null,
                'points' => (int) $a->points,
                'value_minor' => (string) $a->value_minor,
                'restored_points' => (int) $a->restored_points,
                'restored_value_minor' => (string) $a->restored_value_minor,
            ])->all();
    }

    /**
     * Distribute a redemption value/points proportionally across order items,
     * distributing the remainder deterministically by stable item order.
     *
     * @param  array<int, array{order_item_id: int, vendor_id: ?int, line_total: string}>  $items
     * @return array<int, array{order_item_id: int, vendor_id: ?int, points: int, value_minor: string}>
     */
    public function distributeAcrossItems(string $totalValue, int $totalPoints, array $items): array
    {
        if (empty($items)) {
            return [];
        }
        $denominator = bcadd(array_reduce($items, fn ($c, $i) => bcadd($c, $i['line_total'], 2), '0.00'), '0.00', 2);
        if (bccomp($denominator, '0.00', 2) <= 0) {
            return [];
        }

        $allocated = [];
        $usedValue = '0.00';
        $usedPoints = 0;
        $count = count($items);
        foreach ($items as $index => $item) {
            $isLast = $index === $count - 1;
            if ($isLast) {
                $value = bcsub($totalValue, $usedValue, 2);
                $points = $totalPoints - $usedPoints;
            } else {
                $ratio = bcdiv($item['line_total'], $denominator, 12);
                $value = bcmul($totalValue, $ratio, 2);
                $points = (int) bcmul((string) $totalPoints, $ratio, 0);
            }
            $usedValue = bcadd($usedValue, $value, 2);
            $usedPoints += $points;
            $allocated[] = [
                'order_item_id' => $item['order_item_id'],
                'vendor_id' => $item['vendor_id'],
                'points' => $points,
                'value_minor' => $value,
            ];
        }

        return $allocated;
    }
}
