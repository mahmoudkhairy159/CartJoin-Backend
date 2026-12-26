<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Order\App\Contracts\AdminOrderDropdownServiceInterface;
use Modules\Order\App\Http\Requests\Admin\OrderItem\ListOrderItemDropdownRequest;
use Modules\Order\App\Http\Resources\Admin\OrderItem\OrderItemDropdownCollection;

/** The commission adjustment form selects a line from one order at a time. */
class OrderItemController extends Controller
{
    use ApiResponseTrait;

    public function __construct()
    {
        Auth::setDefaultDriver('admin-api');

        $this->middleware('auth:admin-api');
        // Order lines are part of an order; reading them needs no more and no
        // less than reading the order itself.
        $this->middleware(['permission:orders.show'])->only(['listDropdown']);
    }

    /**
     * `GET /order-items/list-dropdown?orderId=…` — `{id, name, image_url}`
     * options for one order's lines.
     */
    public function listDropdown(ListOrderItemDropdownRequest $request, AdminOrderDropdownServiceInterface $dropdowns): JsonResponse
    {
        $paginator = $dropdowns->items($request->integer('orderId'), $request->safe()->except('orderId'));

        return $this->successResponse(new OrderItemDropdownCollection($paginator));
    }
}
