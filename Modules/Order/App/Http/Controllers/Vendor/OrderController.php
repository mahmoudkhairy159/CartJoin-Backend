<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Controllers\Vendor;

use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Http\Requests\Vendor\Order\UpdateOrderStatusRequest;
use Modules\Order\App\Http\Resources\Vendor\Order\OrderCollection;
use Modules\Order\App\Http\Resources\Vendor\Order\OrderResource;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Repositories\OrderItemRepository;

class OrderController
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly OrderServiceInterface $orderService,
        protected readonly OrderItemRepository $orderItemRepository,
    ) {}

    /**
     * List orders that contain items owned by this vendor.
     * Returns only the vendor's own order items, PII-redacted.
     */
    public function index(Request $request): JsonResponse
    {
        $tenantId = (int) $request->header('X-Tenant-ID');
        $vendorId = (int) auth('vendor-api')->id();

        // Get order IDs that contain this vendor's items
        $orderIds = Order::whereHas('items', function ($query) use ($vendorId, $tenantId): void {
            $query->whereHas('variant.product', function ($q) use ($vendorId, $tenantId): void {
                $q->where('vendor_id', $vendorId)
                    ->where('tenant_id', $tenantId);
            });
        })
            ->where('tenant_id', $tenantId)
            ->pluck('id');

        $filters = array_merge($request->query(), ['id' => $orderIds->toArray()]);

        $paginator = $this->orderService->listForTenant($tenantId, $filters);

        return $this->successResponse(
            new OrderCollection($paginator),
            __('order::app.orders.list-retrieved'),
        );
    }

    /**
     * Show an order — only if it contains items owned by this vendor.
     * Returns PII-redacted data (no email/phone).
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) $request->header('X-Tenant-ID');
        $vendorId = (int) auth('vendor-api')->id();

        // Verify vendor owns at least one item in this order
        $this->ensureVendorOwnsOrderItems($tenantId, $vendorId, $id);

        $order = $this->orderService->findOneForTenant($tenantId, $id);

        return $this->successResponse(
            new OrderResource($order),
            __('order::app.orders.retrieved'),
        );
    }

    /**
     * Advance fulfillment status forward only.
     * Vendor may NOT cancel past processing.
     */
    public function updateStatus(UpdateOrderStatusRequest $request, int $id): JsonResponse
    {
        $tenantId = (int) $request->header('X-Tenant-ID');
        $vendorId = (int) auth('vendor-api')->id();

        $this->ensureVendorOwnsOrderItems($tenantId, $vendorId, $id);

        $order = $this->orderService->findOneForTenant($tenantId, $id);

        $to = OrderStatus::from($request->input('status'));
        $actor = auth('vendor-api')->user();

        $updated = $this->orderService->updateStatus($order, $to, $actor, $request->input('comment'));

        return $this->successResponse(
            new OrderResource($updated),
            __('order::app.orders.status-updated'),
        );
    }

    /**
     * Verify the vendor owns at least one order_item in the order.
     * Mirrors Shipping's ensureVendorOwnsOrderItems pattern.
     */
    protected function ensureVendorOwnsOrderItems(int $tenantId, int $vendorId, int $orderId): void
    {
        $owns = DB::table('order_items')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->where('order_items.order_id', $orderId)
            ->where('order_items.tenant_id', $tenantId)
            ->where('products.vendor_id', $vendorId)
            ->where('products.tenant_id', $tenantId)
            ->exists();

        if (! $owns) {
            throw new ModelNotFoundException(
                __('order::app.errors.not-found'),
            );
        }
    }
}
