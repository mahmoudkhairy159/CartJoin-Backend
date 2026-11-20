<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\ApiPagination;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Inventory\App\Models\InventoryMovement;
use Modules\Inventory\App\resources\Tenant\InventoryMovement\InventoryMovementCollection;

class InventoryMovementController extends Controller
{
    use ApiResponseTrait;

    public function __construct()
    {
        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:inventory.movements.show')->only(['index']);
    }

    public function index(Request $request): JsonResponse
    {
        $tenantId = app(TenantContextInterface::class)->id();
        $filters = array_merge(
            $request->only(['type', 'variantId', 'locationId', 'dateRange', 'search']),
            ['tenantId' => $tenantId]
        );

        $movements = InventoryMovement::filter($filters)
            ->orderByDesc('created_at')
            ->with(['variant.product.translations', 'location.translations'])
            ->paginate(ApiPagination::limit($request->input('perPage', 15)));

        return $this->successResponse(new InventoryMovementCollection($movements));
    }
}
