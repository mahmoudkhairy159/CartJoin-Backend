<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Controllers\Admin;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Inventory\App\Contracts\InventoryBalanceServiceInterface;
use Modules\Inventory\App\Http\Requests\Admin\InventoryBalance\ListInventoryBalanceRequest;
use Modules\Inventory\App\resources\Admin\InventoryBalance\InventoryBalanceCollection;

class InventoryBalanceController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly InventoryBalanceServiceInterface $balances)
    {
        $this->middleware('auth:admin-api');
        $this->middleware('permission:inventory.balances.show')->only(['index']);
    }

    public function index(ListInventoryBalanceRequest $request): JsonResponse
    {
        $balances = $this->balances->listForAdmin($request->validated());

        return $this->successResponse(new InventoryBalanceCollection($balances));
    }
}
