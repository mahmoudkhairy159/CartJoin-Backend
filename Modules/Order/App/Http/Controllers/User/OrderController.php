<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Cart\App\Exceptions\FeatureUnavailableException;
use Modules\Order\App\Contracts\CheckoutServiceInterface;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Exceptions\CheckoutValidationException;
use Modules\Order\App\Http\Requests\User\Order\CheckoutRequest;
use Modules\Order\App\Http\Resources\User\Order\OrderCollection;
use Modules\Order\App\Http\Resources\User\Order\OrderResource;

class OrderController
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly CheckoutServiceInterface $checkoutService,
        protected readonly OrderServiceInterface $orderService,
    ) {}

    /**
     * Execute checkout (8-step orchestration).
     */
    public function checkout(CheckoutRequest $request): JsonResponse
    {
        $userId = (int) auth('user-api')->id();
        $tenantId = (int) app(TenantContextInterface::class)->id();
        $idempotencyKey = $request->header('Idempotency-Key', '');

        if (empty($idempotencyKey)) {
            return $this->errorResponse(
                ['idempotency_key' => 'Idempotency-Key header is required.'],
                'Idempotency-Key header is required.',
                422,
            );
        }

        try {
            $order = $this->checkoutService->checkout(
                $userId,
                $tenantId,
                $idempotencyKey,
                $request->validated(),
            );

            // If this is a replay (idempotency hit), return 200; otherwise 201
            $statusCode = $order->wasRecentlyCreated ? 201 : 200;

            return $this->successResponse(
                new OrderResource($order),
                __('order::app.orders.checkout-success'),
                $statusCode,
            );
        } catch (CheckoutValidationException $e) {
            return $this->errorResponse(
                $e->errors,
                $e->getMessage(),
                $e->getCode(),
            );
        } catch (FeatureUnavailableException $e) {
            // The order WAS created and persists (module doc §8 step 8) — only
            // payment initiation was unavailable. 503 rather than 201 so the
            // client never reads "checkout-success" for a checkout that never
            // started a payment.
            return $this->errorResponse(
                ['payment' => $e->getMessage()],
                $e->getMessage(),
                503,
            );
        }
    }

    /**
     * List own orders.
     */
    public function index(Request $request): JsonResponse
    {
        $userId = (int) auth('user-api')->id();
        $tenantId = (int) app(TenantContextInterface::class)->id();
        $filters = $request->query();
        $paginator = $this->orderService->listForUser($userId, $tenantId, $filters);

        return $this->successResponse(
            new OrderCollection($paginator),
            __('order::app.orders.list-retrieved'),
        );
    }

    /**
     * Show own order (404 if not owned).
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $userId = (int) auth('user-api')->id();
        $tenantId = (int) app(TenantContextInterface::class)->id();
        $order = $this->orderService->findOneForUser($userId, $tenantId, $id);

        return $this->successResponse(
            new OrderResource($order),
            __('order::app.orders.retrieved'),
        );
    }

    /**
     * Cancel own order (only pending/confirmed).
     */
    public function cancel(Request $request, int $id): JsonResponse
    {
        $userId = (int) auth('user-api')->id();
        $tenantId = (int) app(TenantContextInterface::class)->id();
        $order = $this->orderService->findOneForUser($userId, $tenantId, $id);

        $actor = auth('user-api')->user();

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
}
