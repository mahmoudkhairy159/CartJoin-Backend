<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminDropdown;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Http\Resources\Admin\Order\OrderCollection;
use Modules\Order\App\Http\Resources\Admin\Order\OrderDropdownCollection;
use Modules\Order\App\Http\Resources\Admin\Order\OrderResource;
use Modules\Order\App\Models\Order;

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
     * `GET /orders/list-dropdown` — `{id, name}` options for an order picker.
     *
     * Deliberately not `index`: `OrderResource` embeds the buyer, the shipping
     * addresses, the notes and the payment trail, none of which belongs in a
     * list of choices. Only the snapshot columns behind the label are selected.
     *
     * `search` reuses `OrderFilter::search()` — it matches the order number and
     * the buyer's name/email/phone, which is how an operator actually finds an
     * order. Matching on PII server-side is fine; **returning** it is not, and
     * the dropdown resource returns none of it.
     */
    public function listDropdown(Request $request): JsonResponse
    {
        $filters = $request->only([
            'search', 'tenantId', 'vendorId', 'userId', 'currencyId', 'status', 'paymentStatus', 'dateRange',
        ]);

        $paginator = Order::query()
            ->select(['id', 'order_number', 'grand_total', 'currency_id', 'tenant_id', 'vendor_id'])
            ->with('currency:id,code')
            ->filter($filters)
            ->orderByDesc('id')
            ->paginate(AdminDropdown::perPageFromRequestDefault(20));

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
