<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Shipping\App\Contracts\ShippingZoneServiceInterface;
use Modules\Shipping\App\Models\ShippingZone;
use Modules\Shipping\App\Repositories\ShippingZoneRepository;

class ShippingZoneService extends BaseService implements ShippingZoneServiceInterface
{
    public function __construct(
        private readonly ShippingZoneRepository $zoneRepository,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->zoneRepository;
    }

    public function listForTenant(int $tenantId, array $filters = []): LengthAwarePaginator
    {
        $filters = array_merge($filters, ['tenantId' => $tenantId]);

        return $this->zoneRepository
            ->getAll(filters: $filters, with: ['regions.regionable'])
            ->paginate(15);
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

        $data['tenant_id'] = $tenantId;

        return DB::transaction(function () use ($data, $regions): ShippingZone {
            $zone = $this->zoneRepository->createOne($data);
            $this->syncRegions($zone, $regions);

            return $zone->fresh(['regions.regionable']);
        });
    }

    public function updateForTenant(int $tenantId, int $id, array $data): bool
    {
        $zone = $this->findOneForTenant($tenantId, $id);

        $regions = $data['regions'] ?? null;
        unset($data['regions']);

        return DB::transaction(function () use ($zone, $data, $regions): bool {
            $updated = $zone->update($data);

            // Only touch regions when the caller passed a regions list.
            if ($regions !== null) {
                $this->syncRegions($zone, $regions);
            }

            return $updated;
        });
    }

    public function deleteForTenant(int $tenantId, int $id): bool
    {
        $zone = $this->findOneForTenant($tenantId, $id);

        return (bool) $zone->delete();
    }

    /**
     * Replace the zone's regions. Each entry: {regionable_type, regionable_id}.
     * Validity (regionable exists) is enforced by StoreShippingZoneRequest.
     */
    public function syncRegions(ShippingZone $zone, array $regions): void
    {
        $zone->regions()->delete();

        $rows = collect($regions)->map(fn (array $r) => [
            'shipping_zone_id' => $zone->id,
            'regionable_type' => $r['regionable_type'],
            'regionable_id' => (int) $r['regionable_id'],
        ])->all();

        if (! empty($rows)) {
            // P→T: $zone was resolved through the tenant-scoped root above;
            // shipping_zone_regions intentionally has no tenant_id column.
            DB::table('shipping_zone_regions')->insert($rows);
        }
    }
}
