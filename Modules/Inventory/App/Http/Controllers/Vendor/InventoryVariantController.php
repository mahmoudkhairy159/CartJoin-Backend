<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Controllers\Vendor;

use App\Traits\ApiResponseTrait;
use App\Traits\ResolvesTenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Inventory\App\Contracts\InventoryVariantServiceInterface;
use Modules\Inventory\App\Http\Requests\Vendor\InventoryVariant\IndexInventoryVariantRequest;
use Modules\Inventory\App\resources\Vendor\InventoryVariant\InventoryVariantCollection;

class InventoryVariantController extends Controller
{
    use ApiResponseTrait;
    use ResolvesTenantContext;

    public function __construct(
        private readonly InventoryVariantServiceInterface $variants,
    ) {
        $this->middleware('auth:vendor-api');
        $this->middleware('vendorPermission:inventory.adjustments.create')->only(['index']);
    }

    public function index(IndexInventoryVariantRequest $request): JsonResponse
    {
        $tenantId = $this->resolvedTenantId();

        if ($tenantId === null) {
            return $this->errorResponse([], __('inventory::app.not-found'), 404);
        }

        $filters = $request->validated();
        $variants = $this->variants->listForVendor(
            (int) Auth::guard('vendor-api')->user()->vendor_id,
            $tenantId,
            $filters,
            (int) ($filters['per_page'] ?? 15),
        );

        return $this->successResponse(
            new InventoryVariantCollection($variants),
            __('inventory::app.variants-retrieved'),
        );
    }
}
