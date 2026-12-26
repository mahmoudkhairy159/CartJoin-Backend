<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Controllers\Vendor;

use App\Traits\ApiResponseTrait;
use App\Traits\ResolvesTenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Inventory\App\Contracts\InventoryAdjustmentServiceInterface;
use Modules\Inventory\App\Http\Requests\Vendor\InventoryAdjustment\ListInventoryAdjustmentRequest;
use Modules\Inventory\App\Http\Requests\Vendor\InventoryAdjustment\StoreInventoryAdjustmentRequest;
use Modules\Inventory\App\resources\Tenant\InventoryAdjustment\InventoryAdjustmentResource;
use Modules\Inventory\App\resources\Vendor\InventoryAdjustment\InventoryAdjustmentCollection;

class InventoryAdjustmentController extends Controller
{
    use ApiResponseTrait;
    use ResolvesTenantContext;

    public function __construct(
        private readonly InventoryAdjustmentServiceInterface $adjustments,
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

    public function index(ListInventoryAdjustmentRequest $request): JsonResponse
    {
        $tenantId = $this->resolvedTenantId();
        if ($tenantId === null) {
            return $this->errorResponse([], __('inventory::app.not-found'), 404);
        }

        $vendorId = (int) Auth::guard('vendor-api')->user()->vendor_id;
        $adjustments = $this->adjustments->listForVendor($tenantId, $vendorId, $request->validated());

        return $this->successResponse(new InventoryAdjustmentCollection($adjustments));
    }

    public function store(StoreInventoryAdjustmentRequest $request): JsonResponse
    {
        $tenantId = $this->resolvedTenantId();
        if ($tenantId === null) {
            return $this->errorResponse([], __('inventory::app.not-found'), 404);
        }

        $adjustment = $this->adjustments->storeForVendor($tenantId, Auth::guard('vendor-api')->user(), $request->validated());
        if ($adjustment === null) {
            return $this->errorResponse([], __('inventory::app.not-found'), 404);
        }

        return $this->successResponse(new InventoryAdjustmentResource($adjustment), __('inventory::app.adjustment-applied'));
    }
}
