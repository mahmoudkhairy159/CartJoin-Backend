<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Controllers\Vendor;

use App\Traits\ApiResponseTrait;
use App\Traits\ResolvesTenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Http\Requests\Vendor\InventoryAdjustment\StoreInventoryAdjustmentRequest;
use Modules\Inventory\App\Models\InventoryAdjustment;
use Modules\Inventory\App\Models\InventoryAdjustmentItem;
use Modules\Inventory\App\resources\Tenant\InventoryAdjustment\InventoryAdjustmentResource;

class InventoryAdjustmentController extends Controller
{
    use ApiResponseTrait;
    use ResolvesTenantContext;

    public function __construct(
        private readonly InventoryServiceInterface $inventoryService,
    ) {
        $this->middleware('auth:vendor-api');
        $this->middleware('vendorPermission:inventory.adjustments.create')->only(['store']);
    }

    public function store(StoreInventoryAdjustmentRequest $request): JsonResponse
    {
        // tenant_id from resolved auth context (X-Tenant-ID header, validated by middleware), never the request body (Principle I, IV).
        $tenantId = $this->resolvedTenantId();

        if ($tenantId === null) {
            return $this->errorResponse([], __('inventory::app.not-found'), 404);
        }

        $vendor = Auth::guard('vendor-api')->user();
        $location = $this->inventoryService->getDefaultLocation($tenantId);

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

        $adjustment = DB::transaction(function () use ($request, $tenantId, $vendor, $location) {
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

        $adjustment->load('items');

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
