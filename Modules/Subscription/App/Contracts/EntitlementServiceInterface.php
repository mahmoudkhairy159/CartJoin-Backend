<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

use Illuminate\Database\Eloquent\Builder;

interface EntitlementServiceInterface
{
    public function scopeVendorOffers(Builder $query): Builder;

    public function canStartSales(int $tenantId): bool;

    public function canPlaceOrder(int $tenantId): bool;

    public function marketplaceAllowed(int $tenantId): bool;

    /** @return array{state: string, access_ends_at: ?string, grace_ends_at: ?string, new_sales_allowed: bool} */
    public function serviceState(int $tenantId): array;

    /** @return array<string, array{used: int, limit: ?int, remaining: ?int}> */
    public function quotaUsage(int $tenantId): array;

    /** @return array{keys: list<string>, service_available: bool, service_state: string, marketplace_allowed: bool} */
    public function packageFeatureAccess(int $tenantId): array;

    public function assertCapacity(int $tenantId, string $resource, int $additional = 1): void;

    /** Check capacity inside the order transaction and return the period to record on each new order. */
    public function orderPeriodForPlacement(int $tenantId, int $orderCount): ?string;
}
