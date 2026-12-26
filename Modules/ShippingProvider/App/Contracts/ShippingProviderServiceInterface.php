<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\ShippingProvider\App\Models\ShippingProvider;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;

interface ShippingProviderServiceInterface extends BaseServiceInterface
{
    public function adminDetail(int $id): ShippingProvider;

    public function availableForTenant(int $tenantId, string $search, int $perPage): LengthAwarePaginator;

    /**
     * Attach the detail-screen aggregates BaseService cannot express:
     * last_label_at / last_rate_quote_at (loadMax) and a zero-filled
     * shipment status breakdown reached through shipment_labels.
     */
    public function attachShowAggregates(ShippingProvider $provider): ShippingProvider;

    /**
     * List providers enabled by a tenant (tenant-scoped).
     */
    public function listTenantProviders(int $tenantId, array $filters = []): LengthAwarePaginator;

    /**
     * Enable a global provider for a tenant. Throws on duplicate activation.
     *
     * @throws \Exception when already enabled.
     */
    public function enableForTenant(int $tenantId, int $providerId, bool $isActive = true): TenantShippingProvider;

    /**
     * Persist encrypted credentials for an enabled provider.
     *
     * @throws \Exception when the provider is not enabled for the tenant.
     */
    public function updateCredentials(int $tenantId, int $providerId, array $credentials): bool;

    /**
     * Toggle the is_active flag on a tenant-provider binding.
     */
    public function updateVendorLabelPolicy(int $tenantId, int $providerId, bool $enabled): void;

    public function toggleActive(int $tenantId, int $providerId, bool $active): bool;

    /**
     * Detach a provider from a tenant (delete the binding).
     */
    public function detachFromTenant(int $tenantId, int $providerId): bool;
}
