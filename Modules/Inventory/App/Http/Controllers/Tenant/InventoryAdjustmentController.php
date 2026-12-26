<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Inventory\App\Contracts\InventoryAdjustmentServiceInterface;
use Modules\Inventory\App\Http\Requests\Tenant\InventoryAdjustment\ListInventoryAdjustmentRequest;
use Modules\Inventory\App\Http\Requests\Tenant\InventoryAdjustment\StoreInventoryAdjustmentRequest;
use Modules\Inventory\App\resources\Tenant\InventoryAdjustment\InventoryAdjustmentCollection;
use Modules\Inventory\App\resources\Tenant\InventoryAdjustment\InventoryAdjustmentResource;

class InventoryAdjustmentController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly InventoryAdjustmentServiceInterface $adjustments,
    ) {
        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:inventory.adjustments.show')->only(['index', 'show']);
        $this->middleware('tenantPermission:inventory.adjustments.create')->only(['store']);
    }

    public function index(ListInventoryAdjustmentRequest $request): JsonResponse
    {
        $tenantId = (int) app(TenantContextInterface::class)->id();
        $adjustments = $this->adjustments->listForTenant($tenantId, $request->validated());

        return $this->successResponse(new InventoryAdjustmentCollection($adjustments));
    }

    public function show(int $id): JsonResponse
    {
        $tenantId = (int) app(TenantContextInterface::class)->id();
        $adjustment = $this->adjustments->findForTenant($tenantId, $id);

        return $this->successResponse(new InventoryAdjustmentResource($adjustment));
    }

    public function store(StoreInventoryAdjustmentRequest $request): JsonResponse
    {
        $tenantId = (int) app(TenantContextInterface::class)->id();
        $adjustment = $this->adjustments->storeForTenant($tenantId, Auth::guard('tenant-api')->user(), $request->validated());
        if ($adjustment === null) {
            return $this->errorResponse([], __('inventory::app.not-found'), 404);
        }

        return $this->successResponse(new InventoryAdjustmentResource($adjustment), __('inventory::app.adjustment-applied'));
    }
}
