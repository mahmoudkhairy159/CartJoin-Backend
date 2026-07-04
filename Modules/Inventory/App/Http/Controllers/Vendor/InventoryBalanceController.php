<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Controllers\Vendor;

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
        $filters = array_merge(
            $request->only(['variantId', 'locationId', 'lowStock']),
            ['vendorId' => $vendor->vendor_id]
        );

        $balances = InventoryBalance::filter($filters)
            ->paginate($request->input('perPage', 15));

        return $this->successResponse(new InventoryBalanceCollection($balances));
    }
}
