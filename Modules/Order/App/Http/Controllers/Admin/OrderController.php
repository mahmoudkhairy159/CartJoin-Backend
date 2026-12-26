<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Order\App\Contracts\AdminOrderDropdownServiceInterface;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Http\Requests\Admin\ListOrdersRequest;
use Modules\Order\App\Http\Requests\Admin\Order\ListOrderDropdownRequest;
use Modules\Order\App\Http\Resources\Admin\Order\OrderCollection;
use Modules\Order\App\Http\Resources\Admin\Order\OrderDropdownCollection;
use Modules\Order\App\Http\Resources\Admin\Order\OrderResource;

class OrderController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly OrderServiceInterface $orderService,
    ) {
        Auth::setDefaultDriver('admin-api');

        $this->middleware('auth:admin-api');
        // `listDropdown` returns strictly less than `index` already does, so it
        // reuses the same key rather than minting a new one.
        $this->middleware(['permission:orders.show'])->only(['index', 'show', 'listDropdown']);
    }

    /**
     * List all orders across all tenants (read-only cross-tenant oversight).
     */
    public function index(ListOrdersRequest $request): JsonResponse
    {
        $filters = $request->filters();
        $paginator = $this->orderService->listForAdmin(
            filters: $filters,
            sortBy: $request->validated('sortBy'),
            sortDirection: $request->validated('sortDirection') ?? 'desc',
            perPage: (int) $request->validated('per_page', 15),
        );

        return $this->successResponse(
            new OrderCollection($paginator),
            __('order::app.orders.list-retrieved'),
        );
    }

    /** Admins can search by buyer details. Results contain only the order ID and label. */
    public function listDropdown(ListOrderDropdownRequest $request, AdminOrderDropdownServiceInterface $dropdowns): JsonResponse
    {
        $paginator = $dropdowns->orders($request->validated());

        return $this->successResponse(new OrderDropdownCollection($paginator));
    }

    /**
     * Show a single order (cross-tenant read-only). `payments` is eager-loaded
     * so the response embeds the order's complete money trail in the same
     * request — the admin Payments list pages it separately for the global view.
     */
    public function show(int $id): JsonResponse
    {
        $order = $this->orderService->findOneById($id, ['tenant', 'currency', 'user', 'vendor', 'items', 'addresses', 'statusHistory', 'notes', 'payments', 'invoice']);

        return $this->successResponse(
            new OrderResource($order),
            __('order::app.orders.retrieved'),
        );
    }
}
