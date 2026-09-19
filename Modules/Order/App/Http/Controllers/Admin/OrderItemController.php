<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminDropdown;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Order\App\Http\Resources\Admin\OrderItem\OrderItemDropdownCollection;
use Modules\Order\App\Models\OrderItem;

/**
 * The only admin surface for `order_items` as a resource in their own right.
 *
 * Until now order lines existed solely as an embedded array on `GET /orders`
 * and `GET /orders/{id}` — which is fine for reading an order and useless for
 * *picking* one line out of one order, which is what the commission-adjustment
 * form needs. `OrderItemFilter` and `Filterable` were already in place; only
 * the route, this controller and the dropdown resource were missing.
 *
 * There is exactly one action, and it is a dropdown. This is **not** a
 * cross-tenant order-line browser: `orderId` is `required`, so the endpoint can
 * only ever answer "which lines are on this order", never "show me every order
 * line on the platform".
 */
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
    public function listDropdown(Request $request): JsonResponse
    {
        $validated = $request->validate([
            // Required, not optional: an unscoped list would page across every
            // order of every tenant, which nothing on this surface wants.
            'orderId' => ['required', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $filters = ['orderId' => (int) $validated['orderId']];
        $search = trim((string) ($validated['search'] ?? ''));
        if ($search !== '') {
            $filters['search'] = $search;
        }

        $paginator = OrderItem::query()
            ->select([
                'id', 'order_id', 'tenant_id', 'product_name', 'variant_name',
                'sku', 'quantity', 'image_url',
            ])
            ->filter($filters)
            ->orderBy('id')
            ->paginate(AdminDropdown::perPageFromRequestDefault(50));

        return $this->successResponse(new OrderItemDropdownCollection($paginator));
    }
}
