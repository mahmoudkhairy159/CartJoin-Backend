<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Inventory\App\resources\Admin\InventoryBalance\InventoryBalanceCollection;
use App\Traits\ApiResponseTrait;
use Illuminate\Routing\Controller;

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
        $filters = $request->only(['tenantId', 'variantId', 'locationId', 'lowStock']);

        $balances = InventoryBalance::filter($filters)
            ->paginate($request->input('perPage', 15));

        return $this->successResponse(new InventoryBalanceCollection($balances));
    }
}
