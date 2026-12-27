<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Http\Requests\Vendor\ListOrdersRequest;
use Modules\Order\App\Http\Requests\Vendor\Order\UpdateOrderStatusRequest;
use Modules\Order\App\Http\Resources\Vendor\Order\OrderCollection;
use Modules\Order\App\Http\Resources\Vendor\Order\OrderResource;
use Modules\VendorAdmin\App\Models\VendorAdmin;

class OrderController
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly OrderServiceInterface $orderService,
    ) {}

    /**
     * List orders that contain items owned by this vendor.
     * Returns only the vendor's own order items, PII-redacted.
     */
    public function index(ListOrdersRequest $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId();
        $vendorId = $this->resolveVendorId();

        $paginator = $this->orderService->listForVendor(
            $tenantId, $vendorId, $request->filters(), (int) $request->validated('per_page', 15),
        );

        return $this->successResponse(
            new OrderCollection($paginator),
            __('order::app.orders.list-retrieved'),
        );
    }

    /**
     * Show an order — only if it contains items owned by this vendor.
     * Returns PII-redacted data (no email/phone).
     */
    public function show(int $id): JsonResponse
    {
        $tenantId = $this->resolveTenantId();
        $vendorId = $this->resolveVendorId();

        // Dual-scoped read: enforces ownership AND constrains the loaded
        // items to this vendor's own lines, so a multi-vendor order can never
        // leak a sibling vendor's lines through this endpoint.
        $order = $this->orderService->findOneForVendor($tenantId, $vendorId, $id);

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
        $tenantId = $this->resolveTenantId();
        $vendorId = $this->resolveVendorId();

        $order = $this->orderService->findOneForVendor($tenantId, $vendorId, $id);

        $to = OrderStatus::from($request->validated('status'));
        $actor = auth('vendor-api')->user();

        $updated = $this->orderService->updateStatus($order, $to, $actor, $request->validated('comment'));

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
     * Settings vendor surface.
     */
    protected function resolveVendorId(): int
    {
        return (int) auth('vendor-api')->user()?->vendor_id;
    }

    /** The approved workspace is resolved by vendor tenant middleware. */
    protected function resolveTenantId(): int
    {
        return (int) app(TenantContextInterface::class)->id();
    }
}
