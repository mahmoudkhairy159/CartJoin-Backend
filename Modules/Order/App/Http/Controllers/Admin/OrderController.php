<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Http\Resources\Admin\Order\OrderCollection;
use Modules\Order\App\Http\Resources\Admin\Order\OrderResource;

class OrderController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly OrderServiceInterface $orderService,
    ) {
        Auth::setDefaultDriver('admin-api');

        $this->middleware('auth:admin-api');
        $this->middleware(['permission:orders.show'])->only(['index', 'show']);
    }

    /**
     * List all orders across all tenants (read-only cross-tenant oversight).
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->query();
        $paginator = $this->orderService->getAll(
            filters: $filters,
            with: ['tenant', 'currency', 'user', 'vendor', 'items', 'statusHistory', 'invoice'],
            sortBy: $request->query('sortBy'),
            sortDirection: $request->query('sortDirection', 'desc'),
            perPage: (int) $request->query('per_page', 15),
        );

        return $this->successResponse(
            new OrderCollection($paginator),
            __('order::app.orders.list-retrieved'),
        );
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
