<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\ApiPagination;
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

        // `productId` and `dateRange` are implemented by InventoryBalanceFilter
        // (:60, :69) and were simply never whitelisted here.
        $filters = array_merge(
            $request->only(['search', 'variantId', 'locationId', 'lowStock', 'productId', 'dateRange']),
            [
                'vendorId' => $vendor->vendor_id,
                'tenantId' => $tenantId,
            ]
        );

        $balances = InventoryBalance::filter($filters)
            // Without this the resource's product identity is dead code and
            // the grid N+1s one query per row.
            ->with(['variant.translations', 'variant.product.translations', 'location.translations'])
            ->paginate($this->perPage($request));

        return $this->successResponse(new InventoryBalanceCollection($balances));
    }

    /**
     * Every other vendor controller reads `per_page`; this one only ever read
     * `perPage`. Both are accepted so existing callers keep working.
     */
    private function perPage(Request $request): int
    {
        return ApiPagination::limit($request->input('per_page', $request->input('perPage')));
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
