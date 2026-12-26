<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Inventory\App\Models\InventoryLocation;

class InventoryLocationRepository extends CustomBaseRepository
{
    public function clearArabicName(int $id): void
    {
        $location = $this->applyTenantPredicate(InventoryLocation::query())->lockForUpdate()->findOrFail($id);
        $location->translations()->where('locale', 'ar')->delete();
    }

    public function hasHistory(int $tenantId, int $id): bool
    {
        foreach (['inventory_balances', 'inventory_reservations', 'inventory_movements', 'inventory_adjustments'] as $table) {
            if (DB::table($table)->where('tenant_id', $tenantId)->where('location_id', $id)->exists()) {
                return true;
            }
        }

        return DB::table('orders')->where('tenant_id', $tenantId)->where('fulfillment_location_id', $id)->exists();
    }

    public function model(): string
    {
        return InventoryLocation::class;
    }

    public function fileFields(): array
    {
        return [];
    }
}
