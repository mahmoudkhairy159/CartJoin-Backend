<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Shipping\App\Contracts\ShippingZoneRepositoryInterface;
use Modules\Shipping\App\Contracts\ShippingZoneServiceInterface;
use Modules\Shipping\App\Models\ShippingZone;

class ShippingZoneService extends BaseService implements ShippingZoneServiceInterface
{
    public function __construct(
        private readonly ShippingZoneRepositoryInterface $zoneRepository,
    ) {}

    protected function getRepository(): ShippingZoneRepositoryInterface
    {
        return $this->zoneRepository;
    }

    public function listForTenant(int $tenantId, array $filters = []): LengthAwarePaginator
    {
        return $this->zoneRepository->zonePage($tenantId, $filters);
    }

    public function findOneForTenant(int $tenantId, int $id): ShippingZone
    {
        $zone = $this->zoneRepository->findOneForTenant($tenantId, $id);

        if (! $zone) {
            throw new ModelNotFoundException(__('shipping::app.errors.not-found'));
        }

        return $zone;
    }

    public function createForTenant(int $tenantId, array $data): ShippingZone
    {
        $regions = $data['regions'] ?? [];
        unset($data['regions']);

        return DB::transaction(function () use ($tenantId, $data, $regions): ShippingZone {
            $zone = $this->zoneRepository->createZone($tenantId, $data);
            $this->syncRegions($zone, $regions);

            return $this->findOneForTenant($tenantId, (int) $zone->id);
        });
    }

    public function updateForTenant(int $tenantId, int $id, array $data): bool
    {
        $regions = $data['regions'] ?? null;
        unset($data['regions']);

        return DB::transaction(function () use ($tenantId, $id, $data, $regions): bool {
            $zone = $this->zoneRepository->lockZone($tenantId, $id)
                ?? throw new ModelNotFoundException(__('shipping::app.errors.not-found'));
            if (! $this->zoneRepository->updateZone($zone, $data)) {
                return false;
            }

            // Only touch regions when the caller passed a regions list.
            if ($regions !== null) {
                $this->syncRegions($zone, $regions);
            }

            return true;
        });
    }

    public function deleteForTenant(int $tenantId, int $id): bool
    {
        $zone = $this->findOneForTenant($tenantId, $id);

        return $this->zoneRepository->deleteZone($zone);
    }

    /**
     * Replace the zone's regions. Each entry: {regionable_type, regionable_id}.
     * Validity (regionable exists) is enforced by StoreShippingZoneRequest.
     */
    public function syncRegions(ShippingZone $zone, array $regions): void
    {
        $this->zoneRepository->replaceRegions($zone, $regions);
    }
}
