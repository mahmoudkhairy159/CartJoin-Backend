<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Controllers\Vendor;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Http\Requests\Vendor\InventoryAdjustment\StoreInventoryAdjustmentRequest;
use Modules\Inventory\App\Models\InventoryAdjustment;
use Modules\Inventory\App\Models\InventoryAdjustmentItem;
use Modules\Inventory\App\resources\Tenant\InventoryAdjustment\InventoryAdjustmentResource;

class InventoryAdjustmentController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly InventoryServiceInterface $inventoryService,
    ) {
        $this->middleware('auth:vendor-api');
        $this->middleware('vendorPermission:inventory.adjustments.create')->only(['store']);
    }

    public function store(StoreInventoryAdjustmentRequest $request): JsonResponse
    {
        $vendor   = Auth::guard('vendor-api')->user();
        $tenantId = $vendor->tenant_id;
        $location = $this->inventoryService->getDefaultLocation($tenantId);

        // Validate all variants belong to this vendor
        $variantIds = collect($request->input('items'))->pluck('variant_id');
        $ownedCount = \DB::table('product_variants')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('products.vendor_id', $vendor->id)
            ->whereIn('product_variants.id', $variantIds)
            ->count();

        if ($ownedCount !== $variantIds->count()) {
            return $this->errorResponse('One or more variants do not belong to this vendor.', 403);
        }

        $adjustment = InventoryAdjustment::create([
            'tenant_id'       => $tenantId,
            'location_id'     => $location->id,
            'reason'          => $request->input('reason'),
            'notes'           => $request->input('notes'),
            'created_by_id'   => $vendor->id,
            'created_by_type' => $vendor->getMorphClass(),
        ]);

        foreach ($request->input('items') as $item) {
            InventoryAdjustmentItem::create([
                'adjustment_id'   => $adjustment->id,
                'variant_id'      => $item['variant_id'],
                'quantity_change' => $item['quantity_change'],
            ]);
        }

        $this->inventoryService->applyAdjustment($adjustment);

        $adjustment->load('items');

        return $this->successResponse(new InventoryAdjustmentResource($adjustment), 201);
    }
}
