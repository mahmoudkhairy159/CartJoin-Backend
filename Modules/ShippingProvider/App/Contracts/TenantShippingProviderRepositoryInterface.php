<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\ShippingProvider\App\Models\ShippingProvider;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;

interface TenantShippingProviderRepositoryInterface
{
    public function listForTenant(int $tenantId, array $filters): LengthAwarePaginator;

    public function findBinding(int $tenantId, int $providerId, bool $lock = false): ?TenantShippingProvider;

    public function createBinding(int $tenantId, ShippingProvider $provider, bool $isActive): TenantShippingProvider;

    public function updateBinding(TenantShippingProvider $binding, array $attributes): bool;

    public function deleteBinding(TenantShippingProvider $binding): bool;

    public function lockTenant(int $tenantId): void;

    public function lockProviderBindings(int $providerId): void;

    public function hasBostaEvidenceForBinding(TenantShippingProvider $binding): bool;

    public function hasBostaEvidenceForProvider(int $providerId): bool;
}
