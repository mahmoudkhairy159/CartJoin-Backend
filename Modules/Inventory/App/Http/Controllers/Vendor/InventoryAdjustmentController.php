<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Controllers\Vendor;

use App\Traits\ApiResponseTrait;
use App\Traits\ResolvesTenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Http\Requests\Vendor\InventoryAdjustment\StoreInventoryAdjustmentRequest;
use Modules\Inventory\App\Models\InventoryAdjustment;
use Modules\Inventory\App\Models\InventoryAdjustmentItem;
use Modules\Inventory\App\resources\Tenant\InventoryAdjustment\InventoryAdjustmentResource;
use Modules\Inventory\App\resources\Vendor\InventoryAdjustment\InventoryAdjustmentCollection;

class InventoryAdjustmentController extends Controller
{
    use ApiResponseTrait;
    use ResolvesTenantContext;

    public function __construct(
        private readonly InventoryServiceInterface $inventoryService,
    ) {
        $this->middleware('auth:vendor-api');
        // No `inventory.adjustments.show` key exists on the vendor ACL
        // (Modules/Inventory/config/vendor_acl.php lists only
        // `inventory.balances.show` and `inventory.adjustments.create`), and
        // permission keys are generated, never hand-written. The read is
        // therefore gated on the same key that authorises writing an
        // adjustment: a vendor who may post one may list the ones it posted.
        $this->middleware('vendorPermission:inventory.adjustments.create')->only(['index', 'store']);
    }

    /**
     * Read-only history of the adjustments touching this vendor's own
     * variants. Dual-scoped: vendorId (resolved through the items' variants,
     * since `inventory_adjustments` has no vendor_id) + the active tenant.
     */
    public function index(Request $request): JsonResponse
    {
        $tenantId = $this->resolvedTenantId();

        if ($tenantId === null) {
            return $this->errorResponse([], __('inventory::app.not-found'), 404);
        }

        $vendor = Auth::guard('vendor-api')->user();

        $filters = array_merge(
            $request->only(['search', 'status', 'locationId', 'dateRange']),
            [
                'vendorId' => $vendor->vendor_id,
                'tenantId' => $tenantId,
            ]
        );

        $adjustments = InventoryAdjustment::filter($filters)
            // Items are redacted to this vendor's own variants: a
            // tenant-authored adjustment may span several vendors.
            ->with(['items' => fn ($query) => $query->whereIn('variant_id', function ($sub) use ($vendor) {
                $sub->select('product_variants.id')
                    ->from('product_variants')
                    ->join('products', 'products.id', '=', 'product_variants.product_id')
                    ->where('products.vendor_id', $vendor->vendor_id);
            })])
            ->paginate(\App\Support\ApiPagination::limit($request->input('per_page', $request->input('perPage'))));

        return $this->successResponse(new InventoryAdjustmentCollection($adjustments));
    }

    public function store(StoreInventoryAdjustmentRequest $request): JsonResponse
    {
        // tenant_id from resolved auth context (X-Tenant-ID header, validated by middleware), never the request body (Principle I, IV).
        $tenantId = $this->resolvedTenantId();

        if ($tenantId === null) {
            return $this->errorResponse([], __('inventory::app.not-found'), 404);
        }

        $vendor = Auth::guard('vendor-api')->user();
        $vendorId = (int) $vendor->vendor_id;

        $variantIds = collect($request->input('items'))->pluck('variant_id');

        // Vendor can only adjust stock on variants owned by its own products
        // in the active tenant. Dual-scoped: vendor_id + tenant_id.
        $ownedCount = DB::table('product_variants')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('products.vendor_id', $vendor->vendor_id)
            ->where('products.tenant_id', $tenantId)
            ->whereIn('product_variants.id', $variantIds)
            ->count();

        if ($ownedCount !== $variantIds->count()) {
            return $this->errorResponse([], __('inventory::app.not-found'), 404);
        }

        $adjustment = DB::transaction(function () use ($request, $tenantId, $vendor, $vendorId) {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
            $location = null;
            if (DB::table('branch_vendor_access')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)->exists()) {
                $locations = \Modules\Inventory\App\Models\InventoryLocation::query()
                    ->where('inventory_locations.tenant_id', $tenantId)->availableForCheckout()->inCheckoutOrder()->select('inventory_locations.*');
                $location = app(\Modules\Vendor\App\Services\VendorFulfillment::class)->scopeLocations($locations, $vendorId, stock: true)->firstOrFail();
            }
            $location ??= $this->inventoryService->getDefaultLocation($tenantId);
            $adjustment = InventoryAdjustment::create([
                'tenant_id' => $tenantId,
                'location_id' => $location->id,
                'reason' => $request->input('reason'),
                'notes' => $request->input('notes'),
                'created_by_id' => $vendor->id,
                'created_by_type' => $vendor->getMorphClass(),
            ]);

            $this->persistItems($adjustment, $request->input('items'));

            $this->inventoryService->applyAdjustment($adjustment);

            return $adjustment;
        });

        // `status` is a DB default and InventoryService::applyAdjustment()
        // transitions it on its own pessimistically-locked instance, so this
        // one still carries a null status in memory — and the resource's
        // `$this->status->value` turned every successful POST into a 500.
        // refresh() before serializing.
        $adjustment->refresh()->load('items');

        return $this->successResponse(new InventoryAdjustmentResource($adjustment), 201);
    }

    private function persistItems(InventoryAdjustment $adjustment, array $items): void
    {
        Collection::make($items)->each(function (array $item) use ($adjustment) {
            InventoryAdjustmentItem::create([
                'adjustment_id' => $adjustment->id,
                'variant_id' => $item['variant_id'],
                'quantity_change' => $item['quantity_change'],
            ]);
        });
    }
}
