<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Shipping\App\Contracts\ShippingMethodServiceInterface;
use Modules\Shipping\App\Models\ShippingMethod;
use Modules\Shipping\App\Models\ShippingZone;
use Modules\Shipping\App\Repositories\ShippingMethodRepository;

class ShippingMethodService extends BaseService implements ShippingMethodServiceInterface
{
    public function __construct(
        private readonly ShippingMethodRepository $methodRepository,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->methodRepository;
    }

    public function listForTenant(int $tenantId, array $filters = []): LengthAwarePaginator
    {
        $filters = array_merge($filters, ['tenantId' => $tenantId]);

        return $this->methodRepository
            ->getAll(filters: $filters, with: ['shippingZone', 'rates'])
            ->paginate(15);
    }

    public function listForZone(int $tenantId, int $zoneId): Collection
    {
        // Verify the zone belongs to the tenant (Principle I — 404 path).
        $this->ensureZoneOwnedByTenant($tenantId, $zoneId);

        return ShippingMethod::query()
            ->where('tenant_id', $tenantId)
            ->where('shipping_zone_id', $zoneId)
            ->orderBy('sort_order')
            ->get();
    }

    public function findOneForTenant(int $tenantId, int $id): ShippingMethod
    {
        $method = ShippingMethod::query()
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->with(['shippingZone', 'rates'])
            ->first();

        if (! $method) {
            throw new ModelNotFoundException(__('shipping::app.errors.not-found'));
        }

        return $method;
    }

    public function createForZone(int $tenantId, int $zoneId, array $data): ShippingMethod
    {
        $this->ensureZoneOwnedByTenant($tenantId, $zoneId);

        $data['tenant_id'] = $tenantId;
        $data['shipping_zone_id'] = $zoneId;

        return $this->methodRepository->createOne($data);
    }

    public function updateForTenant(int $tenantId, int $id, array $data): bool
    {
        $method = $this->findOneForTenant($tenantId, $id);

        return (bool) $method->update($data);
    }

    public function deleteForTenant(int $tenantId, int $id): bool
    {
        $method = $this->findOneForTenant($tenantId, $id);

        return (bool) $method->delete();
    }

    /**
     * @throws ModelNotFoundException when the zone is not owned by the tenant.
     */
    protected function ensureZoneOwnedByTenant(int $tenantId, int $zoneId): void
    {
        $exists = ShippingZone::query()
            ->where('tenant_id', $tenantId)
            ->where('id', $zoneId)
            ->exists();

        if (! $exists) {
            throw new ModelNotFoundException(__('shipping::app.errors.not-found'));
        }
    }
}
