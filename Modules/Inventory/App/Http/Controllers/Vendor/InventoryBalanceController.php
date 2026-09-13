<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Inventory\App\resources\Vendor\InventoryBalance\InventoryBalanceCollection;

class InventoryBalanceController extends Controller
{
    use ApiResponseTrait;

    public function __construct()
    {
        $this->middleware('auth:vendor-api');
        $this->middleware('vendorPermission:inventory.balances.show')->only(['index']);
    }

    public function index(Request $request): JsonResponse
    {
        $vendor = Auth::guard('vendor-api')->user();
        $tenantId = $this->tenantId();

        if ($tenantId === null) {
            return $this->errorResponse([], __('inventory::app.not-found'), 404);
        }

        $filters = array_merge(
            $request->only(['search', 'variantId', 'locationId', 'lowStock']),
            [
                'vendorId' => $vendor->vendor_id,
                'tenantId' => $tenantId,
            ]
        );

        $balances = InventoryBalance::filter($filters)
            ->paginate($request->input('perPage', 15));

        return $this->successResponse(new InventoryBalanceCollection($balances));
    }

    /**
     * Resolve the tenant ID from the merged request context (set by ResolveVendorTenantMiddleware).
     *
     * Never read from the constructor or session — X-Tenant-ID is validated at the middleware
     * boundary, and this lazy resolution ensures the request context is current.
     */
    private function tenantId(): ?int
    {
        $value = app(TenantContextInterface::class)->id();

        return $value ? (int) $value : null;
    }
}
