<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Inventory\App\Contracts\InventoryAdjustmentRepositoryInterface;
use Modules\Inventory\App\Enums\InventoryAdjustmentStatus;
use Modules\Inventory\App\Models\InventoryAdjustment;
use Modules\Inventory\App\Models\InventoryAdjustmentItem;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Inventory\App\Repositories\Concerns\LocksInventoryTenant;
use Modules\Inventory\App\Repositories\Concerns\ScopesVendorInventory;
use Modules\Vendor\App\Contracts\VendorFulfillmentInterface;
use Modules\Vendor\App\Enums\TenantVendorStatus;

final class InventoryAdjustmentRepository extends CustomBaseRepository implements InventoryAdjustmentRepositoryInterface
{
    use LocksInventoryTenant;
    use ScopesVendorInventory;

    public function model(): string
    {
        return InventoryAdjustment::class;
    }

    public function listForTenant(int $tenantId, array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->tenantAdjustments($tenantId)->filter($filters)
            ->orderBy('id')->paginate($perPage, page: $page);
    }

    public function findForTenant(int $tenantId, int $id): InventoryAdjustment
    {
        return $this->tenantAdjustments($tenantId)->findOrFail($id);
    }

    private function tenantAdjustments(int $tenantId): Builder
    {
        return InventoryAdjustment::query()->where('inventory_adjustments.tenant_id', $tenantId)
            ->with(['location.translations', 'items.variant.product.translations']);
    }

    public function listForVendor(int $tenantId, int $vendorId, array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->vendorAdjustments($tenantId, $vendorId)->filter($filters)
            ->orderBy('id')->paginate($perPage, page: $page);
    }

    private function vendorAdjustments(int $tenantId, int $vendorId): Builder
    {
        // A tenant recount may span vendors. Apply the same ownership test to the
        // history row and its eager-loaded lines so counts and quantities agree.
        return InventoryAdjustment::query()->where('inventory_adjustments.tenant_id', $tenantId)
            ->withWhereHas('items', fn ($items) => $items->whereIn('variant_id',
                $this->vendorVariants($tenantId, $vendorId)->select('product_variants.id')));
    }

    private function tenantVariants(int $tenantId): QueryBuilder
    {
        return DB::table('product_variants')->where('tenant_id', $tenantId);
    }

    public function tenantVariantIds(int $tenantId, array $variantIds): array
    {
        return $this->tenantVariants($tenantId)->whereIn('id', $variantIds)->pluck('id')->all();
    }

    public function lockVariants(int $tenantId, ?int $vendorId, array $variantIds): bool
    {
        // Fulfillment assignments are edited under the same tenant then link locks.
        $this->lockTenant($tenantId);
        if ($vendorId !== null) {
            DB::table('tenant_vendors')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)
                ->where('status', TenantVendorStatus::APPROVED->value)->lockForUpdate()->firstOrFail();
            $variants = $this->vendorVariants($tenantId, $vendorId);
        } else {
            // A tenant form can become stale between preflight and this transaction.
            $variants = $this->tenantVariants($tenantId);
        }

        $owned = $variants->whereIn('product_variants.id', $variantIds)
            ->orderBy('product_variants.id')->lockForUpdate()->pluck('product_variants.id');

        return $owned->count() === count($variantIds);
    }

    public function stockLocationForVendor(int $tenantId, int $vendorId): InventoryLocation
    {
        $locations = InventoryLocation::query()->where('inventory_locations.tenant_id', $tenantId)
            ->availableForCheckout()->inCheckoutOrder()->select('inventory_locations.*');

        return app(VendorFulfillmentInterface::class)->scopeLocations($locations, $vendorId, stock: true)->firstOrFail();
    }

    public function createWithItems(array $attributes, array $items): InventoryAdjustment
    {
        $adjustment = $this->requireStored(InventoryAdjustment::create($attributes));
        foreach ($items as $item) {
            $this->requireStored($adjustment->items()->create([
                'variant_id' => $item['variant_id'],
                'quantity_change' => $item['quantity_change'],
            ]));
        }

        return $adjustment;
    }

    public function appliedForVendor(int $tenantId, int $vendorId, int $id): InventoryAdjustment
    {
        return $this->vendorAdjustments($tenantId, $vendorId)->findOrFail($id);
    }

    public function lockWithItems(int $tenantId, int $id): InventoryAdjustment
    {
        return InventoryAdjustment::query()->where('tenant_id', $tenantId)
            ->with('items')->lockForUpdate()->findOrFail($id);
    }

    public function recordQuantities(InventoryAdjustmentItem $item, int $before, int $after): void
    {
        if (! $item->update(['quantity_before' => $before, 'quantity_after' => $after])) {
            throw new \RuntimeException('Inventory adjustment quantities were not persisted.');
        }
    }

    public function markApplied(InventoryAdjustment $adjustment): void
    {
        $this->updateStoredModel($adjustment, ['status' => InventoryAdjustmentStatus::APPLIED]);
    }
}
