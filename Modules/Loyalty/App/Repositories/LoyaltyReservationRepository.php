<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Loyalty\App\Enums\LoyaltyReservationStatus;
use Modules\Loyalty\App\Models\LoyaltyRedemptionReservation;
use Modules\Loyalty\App\Models\OrderLoyaltyRedemption;
use Modules\Loyalty\App\Models\OrderLoyaltyRedemptionAllocation;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Models\Tenant;

final class LoyaltyReservationRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return LoyaltyRedemptionReservation::class;
    }

    public function tenantForHold(int $tenantId): ?Tenant
    {
        return Tenant::withoutActiveScope()->whereKey($tenantId)->first();
    }

    public function lockAttachedOrder(int $tenantId, int $orderId): bool
    {
        Tenant::withoutActiveScope()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

        return Order::where('tenant_id', $tenantId)->whereKey($orderId)->lockForUpdate()->first(['id']) !== null;
    }

    public function queryForTenant(int $tenantId): Builder
    {
        return LoyaltyRedemptionReservation::query()->where('tenant_id', $tenantId);
    }

    public function findByPublicId(int $tenantId, string $publicId, bool $lock = false): ?LoyaltyRedemptionReservation
    {
        $query = $this->queryForTenant($tenantId)->where('public_id', $publicId);

        /** @var LoyaltyRedemptionReservation|null */
        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    public function findByIdempotencyKey(int $tenantId, string $key): ?LoyaltyRedemptionReservation
    {
        /** @var LoyaltyRedemptionReservation|null */
        return $this->queryForTenant($tenantId)->where('idempotency_key', $key)->first();
    }

    /**
     * The cart's not-yet-attached reservation. Per-order children of a
     * multi-vendor split inherit the parent's `cart_id` but carry an
     * `order_id`, and belong to `findActiveForOrder`, never to the cart.
     */
    public function findActiveForCart(int $tenantId, int $cartId, bool $lock = false): ?LoyaltyRedemptionReservation
    {
        /** @var LoyaltyRedemptionReservation|null */
        $query = $this->queryForTenant($tenantId)
            ->where('cart_id', $cartId)
            ->whereNull('order_id')
            ->where('status', LoyaltyReservationStatus::ACTIVE->value)
            ->latest('id');

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    public function findActiveForOrder(int $tenantId, int $orderId, bool $lock = false): ?LoyaltyRedemptionReservation
    {
        /** @var LoyaltyRedemptionReservation|null */
        $query = $this->queryForTenant($tenantId)
            ->where('order_id', $orderId)
            ->whereIn('status', [LoyaltyReservationStatus::ACTIVE->value, LoyaltyReservationStatus::CONSUMED->value])
            ->latest('id');

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    public function orderRedemptionQueryForTenant(int $tenantId): Builder
    {
        return OrderLoyaltyRedemption::query()->where('tenant_id', $tenantId);
    }

    public function findOrderRedemptionByReservation(int $tenantId, int $reservationId): ?OrderLoyaltyRedemption
    {
        /** @var OrderLoyaltyRedemption|null */
        return $this->orderRedemptionQueryForTenant($tenantId)
            ->where('reservation_id', $reservationId)
            ->latest('id')
            ->first();
    }

    public function findAllocationsForOrderRedemption(int $tenantId, int $orderRedemptionId): Collection
    {
        return OrderLoyaltyRedemptionAllocation::query()
            ->where('tenant_id', $tenantId)
            ->where('order_loyalty_redemption_id', $orderRedemptionId)
            ->orderBy('allocation_order')
            ->get();
    }

    public function findAllocationsForOrder(int $tenantId, int $orderId): Collection
    {
        return OrderLoyaltyRedemptionAllocation::query()
            ->where('tenant_id', $tenantId)
            ->whereHas('orderLoyaltyRedemption', function (Builder $q) use ($orderId): void {
                $q->where('order_id', $orderId);
            })
            ->orderBy('allocation_order')
            ->get();
    }
}
