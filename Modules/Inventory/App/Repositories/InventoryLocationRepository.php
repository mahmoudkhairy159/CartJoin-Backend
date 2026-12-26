<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Repositories;

use Illuminate\Container\Container;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Inventory\App\Contracts\InventoryLocationRepositoryInterface;
use Modules\Inventory\App\Enums\InventoryLocationType;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Inventory\App\Repositories\Concerns\LocksInventoryTenant;
use Modules\Vendor\App\Contracts\VendorFulfillmentRepositoryInterface;

class InventoryLocationRepository extends CustomBaseRepository implements InventoryLocationRepositoryInterface
{
    use LocksInventoryTenant;

    public function __construct(Container $app, private readonly VendorFulfillmentRepositoryInterface $fulfillment)
    {
        parent::__construct($app);
    }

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

    public function forCheckout(int $tenantId, ?int $id, ?int $vendorId = null): ?InventoryLocation
    {
        $eligible = InventoryLocation::query()->where('inventory_locations.tenant_id', $tenantId)
            ->availableForCheckout();
        if ($vendorId !== null) {
            $eligible = $this->fulfillment->scopeLocations($eligible, $vendorId);
        }

        return $id !== null
            ? $eligible->findOrFail($id)
            : $eligible->inCheckoutOrder()->select('inventory_locations.*')->first();
    }

    public function createDefaultWarehouse(int $tenantId): InventoryLocation
    {
        $code = 'DEFAULT-'.$tenantId;
        try {
            return DB::transaction(function () use ($tenantId, $code): InventoryLocation {
                $location = $this->requireStored(InventoryLocation::create([
                    'tenant_id' => $tenantId,
                    'code' => $code,
                    'type' => InventoryLocationType::WAREHOUSE,
                    'is_active' => true,
                    'en' => ['name' => 'Default Warehouse'],
                    'ar' => ['name' => 'المستودع الافتراضي'],
                ]));
                foreach ($location->translations as $translation) {
                    $this->requireStored($translation);
                }

                return $location;
            });
        } catch (UniqueConstraintViolationException) {
            // A concurrent request can create the default first.
            return InventoryLocation::query()->where('inventory_locations.tenant_id', $tenantId)
                ->whereNull('tenant_branch_id')->where('is_active', 1)
                ->where('code', $code)->lockForUpdate()->firstOrFail();
        }
    }

    public function findForDeletion(int $id): InventoryLocation
    {
        return $this->applyTenantPredicate(InventoryLocation::query())->findOrFail($id);
    }
}
