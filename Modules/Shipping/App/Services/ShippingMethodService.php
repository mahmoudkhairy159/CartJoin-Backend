<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Services;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Shipping\App\Contracts\ShippingMethodServiceInterface;
use Modules\Shipping\App\Models\ShippingMethod;
use Modules\Shipping\App\Repositories\ShippingMethodRepository;
use Modules\Shipping\App\Repositories\ShippingZoneRepository;

class ShippingMethodService extends BaseService implements ShippingMethodServiceInterface
{
    public function __construct(
        private readonly ShippingMethodRepository $methodRepository,
        private readonly ShippingZoneRepository $zoneRepository,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->methodRepository;
    }

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15, ?string $sortBy = null, string $sortDirection = 'desc'): LengthAwarePaginator
    {
        $filters = array_merge($filters, ['tenantId' => $tenantId]);

        return $this->methodRepository
            ->getAll(filters: $filters, with: ['translations', 'shippingZone.translations'], sortBy: $sortBy, sortDirection: $sortDirection)
            ->paginate(ApiPagination::limit($perPage));
    }

    public function listForZone(int $tenantId, int $zoneId): Collection
    {
        // Verify the zone belongs to the tenant (Principle I — 404 path).
        $this->ensureZoneOwnedByTenant($tenantId, $zoneId);

        return $this->methodRepository->listForZone($tenantId, $zoneId);
    }

    public function findOneForTenant(int $tenantId, int $id): ShippingMethod
    {
        $method = $this->methodRepository->findOneForTenant($tenantId, $id);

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
        if (! $this->zoneRepository->existsForTenant($tenantId, $zoneId)) {
            throw new ModelNotFoundException(__('shipping::app.errors.not-found'));
        }
    }
}
