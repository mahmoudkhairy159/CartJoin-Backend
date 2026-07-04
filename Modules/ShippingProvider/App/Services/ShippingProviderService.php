<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\ShippingProvider\App\Contracts\ShippingProviderServiceInterface;
use Modules\ShippingProvider\App\Models\ShippingProvider;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;
use Modules\ShippingProvider\App\Repositories\ShippingProviderRepository;
use Modules\ShippingProvider\App\Repositories\TenantShippingProviderRepository;

class ShippingProviderService extends BaseService implements ShippingProviderServiceInterface
{
    public function __construct(
        private readonly ShippingProviderRepository $providerRepository,
        private readonly TenantShippingProviderRepository $tenantProviderRepository,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->providerRepository;
    }

    public function listTenantProviders(int $tenantId, array $filters = []): LengthAwarePaginator
    {
        $filters = array_merge($filters, ['tenantId' => $tenantId]);

        return $this->tenantProviderRepository->getAll(
            filters: $filters,
            with: ['provider'],
        )->paginate(15);
    }

    public function enableForTenant(int $tenantId, int $providerId): TenantShippingProvider
    {
        $provider = ShippingProvider::findOrFail($providerId);

        $existing = TenantShippingProvider::query()
            ->where('tenant_id', $tenantId)
            ->where('provider_id', $providerId)
            ->first();

        if ($existing) {
            throw new \Exception(__('shippingprovider::app.tenant.shipping_providers.already-enabled'));
        }

        return DB::transaction(function () use ($tenantId, $providerId) {
            return TenantShippingProvider::create([
                'tenant_id' => $tenantId,
                'provider_id' => $providerId,
                'is_active' => true,
            ]);
        });
    }

    public function updateCredentials(int $tenantId, int $providerId, array $credentials): bool
    {
        $binding = $this->resolveTenantBinding($tenantId, $providerId);

        return DB::transaction(function () use ($binding, $credentials) {
            return $binding->update(['credentials' => $credentials]);
        });
    }

    public function toggleActive(int $tenantId, int $providerId, bool $active): bool
    {
        $binding = $this->resolveTenantBinding($tenantId, $providerId);

        return DB::transaction(function () use ($binding, $active) {
            return $binding->update(['is_active' => $active]);
        });
    }

    public function detachFromTenant(int $tenantId, int $providerId): bool
    {
        $binding = $this->resolveTenantBinding($tenantId, $providerId);

        return DB::transaction(fn () => (bool) $binding->delete());
    }

    /**
     * Resolve a tenant-provider binding or raise a "not found" — used by
     * every cross-tenant-touching method so a missing/wrong-tenant row maps
     * uniformly to a 404 in the controller layer (Principle I).
     *
     * @throws \Exception when the binding does not exist.
     */
    protected function resolveTenantBinding(int $tenantId, int $providerId): TenantShippingProvider
    {
        $binding = TenantShippingProvider::query()
            ->where('tenant_id', $tenantId)
            ->where('provider_id', $providerId)
            ->first();

        if (! $binding) {
            throw new \Exception(__('shippingprovider::app.tenant.shipping_providers.not-enabled'));
        }

        return $binding;
    }
}
