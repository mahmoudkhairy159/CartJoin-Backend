<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Controllers\Vendor;

use App\Traits\ApiResponseTrait;
use App\Traits\ResolvesTenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Inventory\App\Contracts\InventoryBalanceServiceInterface;
use Modules\Inventory\App\Http\Requests\Vendor\InventoryBalance\ListInventoryBalanceRequest;
use Modules\Inventory\App\resources\Vendor\InventoryBalance\InventoryBalanceCollection;

class InventoryBalanceController extends Controller
{
    use ApiResponseTrait;
    use ResolvesTenantContext;

    public function __construct(private readonly InventoryBalanceServiceInterface $balances)
    {
        $this->middleware('auth:vendor-api');
        $this->middleware('vendorPermission:inventory.balances.show')->only(['index']);
    }

    public function index(ListInventoryBalanceRequest $request): JsonResponse
    {
        $tenantId = $this->resolvedTenantId();
        if ($tenantId === null) {
            return $this->errorResponse([], __('inventory::app.not-found'), 404);
        }

        $vendorId = (int) Auth::guard('vendor-api')->user()->vendor_id;
        $balances = $this->balances->listForVendor($tenantId, $vendorId, $request->validated());

        return $this->successResponse(new InventoryBalanceCollection($balances));
    }
}
