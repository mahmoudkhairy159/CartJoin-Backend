<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Loyalty\App\Models\LoyaltyRedemptionReservation;
use Modules\Loyalty\App\Models\LoyaltyReservationAllocation;
use Modules\Loyalty\App\Models\OrderLoyaltyRedemption;
use Modules\Loyalty\App\Models\OrderLoyaltyRedemptionAllocation;
use Modules\Tenant\App\Models\Tenant;

interface LoyaltyReservationRepositoryInterface
{
    public function tenantForHold(int $tenantId): ?Tenant;

    public function lockAttachedOrder(int $tenantId, int $orderId): bool;

    public function queryForTenant(int $tenantId): Builder;

    public function findByPublicId(int $tenantId, string $publicId, bool $lock = false): ?LoyaltyRedemptionReservation;

    public function findByIdempotencyKey(int $tenantId, string $key): ?LoyaltyRedemptionReservation;

    public function findActiveForCart(int $tenantId, int $cartId, bool $lock = false): ?LoyaltyRedemptionReservation;

    public function findActiveForOrder(int $tenantId, int $orderId, bool $lock = false): ?LoyaltyRedemptionReservation;

    public function orderRedemptionQueryForTenant(int $tenantId): Builder;

    public function findOrderRedemptionByReservation(int $tenantId, int $reservationId): ?OrderLoyaltyRedemption;

    public function findAllocationsForOrder(int $tenantId, int $orderId): Collection;

    public function allocationQueryForTenant(int $tenantId): Builder;

    public function orderAllocationQueryForTenant(int $tenantId): Builder;

    public function restorationExists(int $tenantId, int $redemptionId, string $sourceKey): bool;

    public function recordRestoration(array $attributes): void;

    public function createOrderRedemption(array $attributes): OrderLoyaltyRedemption;

    public function createOrderRedemptionAllocation(array $attributes): OrderLoyaltyRedemptionAllocation;

    public function createReservation(array $attributes): LoyaltyRedemptionReservation;

    public function createReservationAllocation(array $attributes): LoyaltyReservationAllocation;

    public function updateOrderRedemption(OrderLoyaltyRedemption $record, array $values): void;

    public function updateOrderRedemptionAllocation(OrderLoyaltyRedemptionAllocation $record, array $values): void;

    public function updateReservation(LoyaltyRedemptionReservation $record, array $values): void;

    public function updateReservationAllocation(LoyaltyReservationAllocation $record, array $values): void;
}
