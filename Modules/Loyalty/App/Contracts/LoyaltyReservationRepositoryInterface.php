<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\Loyalty\App\Models\LoyaltyRedemptionReservation;
use Modules\Loyalty\App\Models\OrderLoyaltyRedemption;
use Modules\Loyalty\App\Models\OrderLoyaltyRedemptionAllocation;

interface LoyaltyReservationRepositoryInterface
{
    public function queryForTenant(int $tenantId): Builder;

    public function findByPublicId(int $tenantId, string $publicId, bool $lock = false): ?LoyaltyRedemptionReservation;

    public function findByIdempotencyKey(int $tenantId, string $key): ?LoyaltyRedemptionReservation;

    public function findActiveForCart(int $tenantId, int $cartId): ?LoyaltyRedemptionReservation;

    public function findActiveForOrder(int $tenantId, int $orderId): ?LoyaltyRedemptionReservation;

    public function orderRedemptionQueryForTenant(int $tenantId): Builder;

    public function findOrderRedemptionByReservation(int $tenantId, int $reservationId): ?OrderLoyaltyRedemption;

    public function findAllocationsForOrderRedemption(int $tenantId, int $orderRedemptionId): \Illuminate\Support\Collection;

    /** @return \Illuminate\Support\Collection<int, OrderLoyaltyRedemptionAllocation> */
    public function findAllocationsForOrder(int $tenantId, int $orderId): \Illuminate\Support\Collection;
}
