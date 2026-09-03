<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Http\Requests\Tenant\Order\AddNoteRequest;
use Modules\Order\App\Http\Requests\Tenant\Order\UpdateOrderStatusRequest;
use Modules\Order\App\Http\Resources\Tenant\Order\OrderCollection;
use Modules\Order\App\Http\Resources\Tenant\Order\OrderResource;

class OrderController
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly OrderServiceInterface $orderService,
    ) {}

    /**
     * List all orders for the tenant.
     */
    public function index(Request $request): JsonResponse
    {
        $tenantId = (int) app(TenantContextInterface::class)->id();
        $filters = $request->query();
        $paginator = $this->orderService->listForTenant($tenantId, $filters);

        // 079-multi-vendor-checkout: orders.invoice_id is a real FK now —
        // eager-load it directly, no lazy cross-module lookup needed.
        $paginator->getCollection()->load('invoice');

        return $this->successResponse(
            new OrderCollection($paginator),
            __('order::app.orders.list-retrieved'),
        );
    }

    /**
     * Show a single order (scoped to tenant).
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) app(TenantContextInterface::class)->id();
        $order = $this->orderService->findOneForTenant($tenantId, $id)->load('invoice');

        return $this->successResponse(
            new OrderResource($order),
            __('order::app.orders.retrieved'),
        );
    }

    /**
     * Update order status (tenant admin).
     */
    public function updateStatus(UpdateOrderStatusRequest $request, int $id): JsonResponse
    {
        $tenantId = (int) app(TenantContextInterface::class)->id();
        $order = $this->orderService->findOneForTenant($tenantId, $id);

        $to = OrderStatus::from($request->input('status'));
        $actor = auth('tenant-api')->user();

        $updated = $this->orderService->updateStatus(
            $order,
            $to,
            $actor,
            $request->input('comment'),
        );

        return $this->successResponse(
            new OrderResource($updated),
            __('order::app.orders.status-updated'),
        );
    }

    /**
     * Cancel an order (tenant admin — allowed at any pre-delivered status).
     */
    public function cancel(Request $request, int $id): JsonResponse
    {
        $tenantId = (int) app(TenantContextInterface::class)->id();
        $order = $this->orderService->findOneForTenant($tenantId, $id);

        $actor = auth('tenant-api')->user();
        $updated = $this->orderService->updateStatus(
            $order,
            OrderStatus::CANCELLED,
            $actor,
            $request->input('reason', ''),
        );

        return $this->successResponse(
            new OrderResource($updated),
            __('order::app.orders.cancelled'),
        );
    }

    /**
     * Add a note to an order.
     */
    public function addNote(AddNoteRequest $request, int $id): JsonResponse
    {
        $tenantId = (int) app(TenantContextInterface::class)->id();
        $order = $this->orderService->findOneForTenant($tenantId, $id);

        $actor = auth('tenant-api')->user();
        $note = $this->orderService->addNote(
            $order,
            $request->input('body'),
            $request->boolean('is_internal', true),
            $actor,
        );

        return $this->successResponse(
            $note,
            __('order::app.orders.note-added'),
            201,
        );
    }

    /**
     * Export orders (queued, returns job id).
     */
    public function export(Request $request): JsonResponse
    {
        $tenantId = (int) app(TenantContextInterface::class)->id();
        $filters = $request->query();

        // Export delegates to a queued job (standard export pattern)
        // For MVP, the export job is a stub — it will be wired to a real
        // queued job via the established export pattern.
        $jobId = $this->orderService->export($filters);

        return $this->successResponse(
            ['job_id' => $jobId],
            __('order::app.orders.export-started'),
        );
    }
}
