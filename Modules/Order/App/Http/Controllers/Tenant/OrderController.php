<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Controllers\Tenant;

use Modules\Order\App\Http\Requests\Tenant\Order\RetryGiftCardSettlementRequest;
use Modules\Order\App\Http\Requests\Tenant\Order\RetryWalletSettlementRequest;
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
        if ($to === OrderStatus::CANCELLED) {
            abort_unless($actor?->hasPermission('orders.cancel'), 403);
        }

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

    public function retryGiftCardSettlement(RetryGiftCardSettlementRequest $request, int $id): JsonResponse
    {
        $order = $this->orderService->retryGiftCardSettlement(
            (int) app(TenantContextInterface::class)->id(), $id, $request->integer('expected_attempts'),
            $request->validated('reason'), $request->user('tenant-api'),
        );

        return $this->successResponse(new OrderResource($order), __('giftcard::staff.settlement_retry_queued'), 202);
    }

    public function retryWalletSettlement(RetryWalletSettlementRequest $request, int $id): JsonResponse
    {
        $order = $this->orderService->retryWalletSettlement(
            (int) app(TenantContextInterface::class)->id(), $id, $request->integer('expected_attempts'),
            $request->validated('reason'), $request->user('tenant-api'),
        );

        return $this->successResponse(new OrderResource($order), __('order::app.wallet-settlement-retry-queued'), 202);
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

}
