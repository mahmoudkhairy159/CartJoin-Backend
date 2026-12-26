<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Inventory\App\Contracts\InventoryMovementServiceInterface;
use Modules\Inventory\App\Http\Requests\Tenant\InventoryMovement\ListInventoryMovementRequest;
use Modules\Inventory\App\resources\Tenant\InventoryMovement\InventoryMovementCollection;

class InventoryMovementController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly InventoryMovementServiceInterface $movements)
    {
        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:inventory.movements.show')->only(['index']);
    }

    public function index(ListInventoryMovementRequest $request): JsonResponse
    {
        $tenantId = (int) app(TenantContextInterface::class)->id();
        $movements = $this->movements->listForTenant($tenantId, $request->validated());

        return $this->successResponse(new InventoryMovementCollection($movements));
    }
}
