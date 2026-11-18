<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

use Illuminate\Database\Eloquent\Builder;

interface EntitlementServiceInterface
{
    public function scopeVendorOffers(Builder $query): Builder;

    public function canStartSales(int $tenantId): bool;

    public function marketplaceAllowed(int $tenantId): bool;

    /** @return array{keys: list<string>, service_available: bool, marketplace_allowed: bool} */
    public function packageFeatureAccess(int $tenantId): array;

    public function assertCapacity(int $tenantId, string $resource, int $additional = 1): void;
}
