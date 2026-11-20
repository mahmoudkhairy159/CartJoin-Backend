<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Controllers\Tenant;

use App\Support\ApiPagination;
use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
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
        $tenantId = app(TenantContextInterface::class)->id();
        $filters = array_merge(
            $request->only(['search', 'variantId', 'locationId', 'lowStock']),
            ['tenantId' => $tenantId]
        );

        $balances = InventoryBalance::filter($filters)
            ->with(['variant.product.translations', 'location.translations'])
            ->paginate(ApiPagination::limit($request->input('perPage', 15)));

        return $this->successResponse(new InventoryBalanceCollection($balances));
    }

    public function show(int $variantId): JsonResponse
    {
        $tenantId = app(TenantContextInterface::class)->id();

        $balance = InventoryBalance::where('tenant_id', $tenantId)
            ->where('variant_id', $variantId)
            ->with(['variant.product.translations', 'location.translations'])
            ->firstOrFail();

        return $this->successResponse(new InventoryBalanceResource($balance));
    }
}
