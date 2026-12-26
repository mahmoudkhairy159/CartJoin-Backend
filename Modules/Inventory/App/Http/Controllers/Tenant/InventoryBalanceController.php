<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Inventory\App\Contracts\InventoryBalanceServiceInterface;
use Modules\Inventory\App\Http\Requests\Tenant\InventoryBalance\ListInventoryBalanceRequest;
use Modules\Inventory\App\resources\Tenant\InventoryBalance\InventoryBalanceCollection;
use Modules\Inventory\App\resources\Tenant\InventoryBalance\InventoryBalanceResource;

class InventoryBalanceController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly InventoryBalanceServiceInterface $balances)
    {
        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:inventory.balances.show')->only(['index', 'show']);
    }

    public function index(ListInventoryBalanceRequest $request): JsonResponse
    {
        $tenantId = (int) app(TenantContextInterface::class)->id();
        $balances = $this->balances->listForTenant($tenantId, $request->validated());

        return $this->successResponse(new InventoryBalanceCollection($balances));
    }

    public function show(int $variantId): JsonResponse
    {
        $tenantId = (int) app(TenantContextInterface::class)->id();
        $balance = $this->balances->findForTenant($tenantId, $variantId);

        return $this->successResponse(new InventoryBalanceResource($balance));
    }
}
