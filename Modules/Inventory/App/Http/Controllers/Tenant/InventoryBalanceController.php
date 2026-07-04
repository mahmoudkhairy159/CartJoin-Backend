<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Controllers\Tenant;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Inventory\App\resources\Tenant\InventoryBalance\InventoryBalanceCollection;
use Modules\Inventory\App\resources\Tenant\InventoryBalance\InventoryBalanceResource;

class InventoryBalanceController extends Controller
{
    use ApiResponseTrait;

    public function __construct()
    {
        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:inventory.balances.show')->only(['index', 'show']);
    }

    public function index(Request $request): JsonResponse
    {
        $tenantId = Auth::guard('tenant-api')->user()->tenant_id;
        $filters  = array_merge(
            $request->only(['variantId', 'locationId', 'lowStock']),
            ['tenantId' => $tenantId]
        );

        $balances = InventoryBalance::filter($filters)
            ->paginate($request->input('perPage', 15));

        return $this->successResponse(new InventoryBalanceCollection($balances));
    }

    public function show(int $variantId): JsonResponse
    {
        $tenantId = Auth::guard('tenant-api')->user()->tenant_id;

        $balance = InventoryBalance::where('tenant_id', $tenantId)
            ->where('variant_id', $variantId)
            ->firstOrFail();

        return $this->successResponse(new InventoryBalanceResource($balance));
    }
}
