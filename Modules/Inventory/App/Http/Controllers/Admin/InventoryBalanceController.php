<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Controllers\Admin;

use App\Support\ApiPagination;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Inventory\App\resources\Admin\InventoryBalance\InventoryBalanceCollection;

class InventoryBalanceController extends Controller
{
    use ApiResponseTrait;

    public function __construct()
    {
        $this->middleware('auth:admin-api');
        $this->middleware('permission:inventory.balances.show')->only(['index']);
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->only(['search', 'tenantId', 'variantId', 'locationId', 'lowStock', 'vendorId', 'productId']);

        $balances = InventoryBalance::filter($filters)
            // Readable Variant/Location columns: the FE has no variant or
            // location list feature to resolve bare ids against, so the rows
            // carry their labels (variant → product name for the title).
            ->with(['variant.product.translations', 'location.translations'])
            ->paginate(ApiPagination::limit($request->input('perPage', 15)));

        return $this->successResponse(new InventoryBalanceCollection($balances));
    }
}
