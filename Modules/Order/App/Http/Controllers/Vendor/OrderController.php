<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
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
use Modules\Order\App\Repositories\OrderItemRepository;
use Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware;
use Modules\VendorAdmin\App\Models\VendorAdmin;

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
        $tenantId = $this->resolveTenantId($request);
        $vendorId = $this->resolveVendorId();

        // Vendor scoping is applied through the `vendorId` filter, which
        // derives ownership via order_items.product_id → products.vendor_id.
        // The caller's own query string must never be able to widen this, so
        // the scoping keys are merged LAST.
        $filters = array_merge($request->query(), [
            'tenantId' => $tenantId,
            'vendorId' => $vendorId,
        ]);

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
        $tenantId = $this->resolveTenantId($request);
        $vendorId = $this->resolveVendorId();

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
        $tenantId = $this->resolveTenantId($request);
        $vendorId = $this->resolveVendorId();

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
     * The authenticated vendor admin's OWNING VENDOR id.
     *
     * `auth('vendor-api')` resolves a {@see VendorAdmin},
     * so `->id()` is that admin's own primary key — NOT the vendor it belongs
     * to. Using `->id()` here silently scopes every query to an unrelated
     * vendor whose id happens to match the admin's, which both leaks another
     * vendor's orders and 404s the caller's own. Always hop through
     * `->user()->vendor_id`, mirroring `ResolveVendorTenantMiddleware` and the
     * Settings vendor surface.
     */
    protected function resolveVendorId(): int
    {
        return (int) auth('vendor-api')->user()?->vendor_id;
    }

    /**
     * The active tenant workspace, as validated and merged by
     * {@see ResolveVendorTenantMiddleware}
     * (which also enforces the `approved` `tenant_vendors` link and 404s
     * otherwise). Falls back to the raw header only so the method stays
     * usable if the middleware is ever absent — the middleware, not this
     * fallback, is the trust boundary.
     */
    protected function resolveTenantId(Request $request): int
    {
        return (int) app(TenantContextInterface::class)->id();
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
