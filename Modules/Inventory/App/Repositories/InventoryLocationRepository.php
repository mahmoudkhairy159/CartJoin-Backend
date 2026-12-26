<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Repositories;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Inventory\App\Contracts\InventoryLocationRepositoryInterface;
use Modules\Inventory\App\Enums\InventoryLocationType;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Inventory\App\Repositories\Concerns\LocksInventoryTenant;

class InventoryLocationRepository extends CustomBaseRepository implements InventoryLocationRepositoryInterface
{
    use LocksInventoryTenant;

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

    public function findForTenant(int $tenantId, int $id): InventoryLocation
    {
        return InventoryLocation::query()->where('inventory_locations.tenant_id', $tenantId)->findOrFail($id);
    }

    public function forCheckout(int $tenantId, ?int $id): ?InventoryLocation
    {
        $eligible = InventoryLocation::query()->where('inventory_locations.tenant_id', $tenantId)
            ->availableForCheckout();

        return $id !== null
            ? $eligible->findOrFail($id)
            : $eligible->inCheckoutOrder()->select('inventory_locations.*')->first();
    }

    public function createDefaultWarehouse(int $tenantId): InventoryLocation
    {
        $code = 'DEFAULT-'.$tenantId;
        try {
            $location = InventoryLocation::create([
                'tenant_id' => $tenantId,
                'code' => $code,
                'type' => InventoryLocationType::WAREHOUSE,
                'is_active' => true,
            ]);
            $location->translateOrNew('en')->name = 'Default Warehouse';
            $location->translateOrNew('ar')->name = 'المستودع الافتراضي';
            $location->save();

            return $location;
        } catch (QueryException $exception) {
            // A concurrent request can create the default first.
            if ($exception->getCode() !== '23000') {
                throw $exception;
            }

            return InventoryLocation::query()->where('inventory_locations.tenant_id', $tenantId)
                ->whereNull('tenant_branch_id')->where('is_active', 1)
                ->where('code', $code)->firstOrFail();
        }
    }

    public function findForDeletion(int $id): InventoryLocation
    {
        return $this->applyTenantPredicate(InventoryLocation::query())->findOrFail($id);
    }
}
