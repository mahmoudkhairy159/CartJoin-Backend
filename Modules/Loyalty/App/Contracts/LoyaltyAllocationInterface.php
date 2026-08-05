<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Contracts;

/**
 * Read-only access to published order/item/vendor redemption allocations for
 * SettlementPayout, without exposing Loyalty models directly.
 */
interface LoyaltyAllocationInterface
{
    /**
     * @return array<int, array{order_item_id: int, vendor_id: ?int, points: int, value_minor: string, restored_points: int, restored_value_minor: string}>
     */
    public function forOrder(int $tenantId, int $orderId): array;
}
