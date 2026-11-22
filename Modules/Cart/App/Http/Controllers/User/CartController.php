<?php

declare(strict_types=1);

namespace Modules\Cart\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Cart\App\Contracts\CartServiceInterface;
use Modules\Cart\App\Exceptions\CartItemNotFoundException;
use Modules\Cart\App\Exceptions\CouponRejectedException;
use Modules\Cart\App\Exceptions\FeatureUnavailableException;
use Modules\Cart\App\Http\Requests\User\Cart\ApplyCouponRequest;
use Modules\Cart\App\Http\Requests\User\Cart\ApplyGiftCardRequest;
use Modules\Cart\App\Http\Requests\User\Cart\ApplyLoyaltyRedemptionRequest;
use Modules\Cart\App\Http\Requests\User\Cart\PreviewLoyaltyRedemptionRequest;
use Modules\Cart\App\Http\Requests\User\Cart\ShippingEstimateRequest;
use Modules\Cart\App\Http\Requests\User\Cart\StoreCartItemRequest;
use Modules\Cart\App\Http\Requests\User\Cart\UpdateCartItemRequest;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartItem;
use Modules\Cart\App\resources\User\Cart\CartItemResource;
use Modules\Cart\App\resources\User\Cart\CartResource;
use Modules\Storefront\App\Exceptions\StorefrontMaintenanceException;
use Modules\Subscription\App\Exceptions\NewPurchasesUnavailableException;

class CartController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected CartServiceInterface $cartService,
    ) {
        Auth::setDefaultDriver('user-api');

        $this->middleware('auth:user-api');
    }

    /**
     * Resolve the tenant id from the storefront context (X-Tenant-Id header),
     * never from the request body or query parameters (Constitution Principle I).
     * Returns null when unresolved.
     */
    protected function resolveTenantId(Request $request): ?int
    {
        return app(TenantContextInterface::class)->id();
    }

    /**
     * Require a resolved tenant id — returns the int or a 422 JSON response.
     * Callers must `return` the result to short-circuit.
     */
    protected function requireTenantId(Request $request): int|JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);

        if ($tenantId === null) {
            return $this->errorResponse([], __('cart::app.cart.tenant-missing'), 422);
        }

        return $tenantId;
    }

    /**
     * Resolve (or create) the buyer's cart for the resolved tenant.
     */
    protected function resolveCart(Request $request): Cart
    {
        $tenantId = $this->resolveTenantId($request);
        $userId = (int) Auth::guard('user-api')->id();

        return $this->cartService->getOrCreateForUser($userId, $tenantId);
    }

    /**
     * Resolve a cart item scoped to the buyer's cart + tenant. Wrong owner →
     * null (caller turns this into a 404). Explicit itemId param keeps the
     * 404 path in the controller's hands.
     */
    protected function resolveOwnedItem(int $itemId, int $tenantId, int $userId): ?CartItem
    {
        return CartItem::query()
            ->where('id', $itemId)
            ->where('tenant_id', $tenantId)
            ->whereHas('cart', fn ($q) => $q->where('user_id', $userId))
            ->first();
    }

    /**
     * GET /api/user/v1/cart — view active cart with server-priced totals.
     */
    public function repeatOrder(Request $request, int $orderId): JsonResponse
    {
        abort_if($this->resolveTenantId($request) === null, 404);
        try {
            $cart = $this->cartService->repeatOrder($this->resolveCart($request), $orderId);
        } catch (NewPurchasesUnavailableException|StorefrontMaintenanceException $e) {
            return $this->newPurchasesUnavailable($e);
        }

        return $this->successResponse(new CartResource($cart));
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $tenantId = $this->requireTenantId($request);
            if ($tenantId instanceof JsonResponse) {
                return $tenantId;
            }

            $cart = $this->resolveCart($request);
            $cart = $this->cartService->list($cart);

            return $this->successResponse(new CartResource($cart), __('cart::app.cart.retrieved'));
        } catch (Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    /**
     * POST /api/user/v1/cart/items — add a variant.
     */
    public function store(StoreCartItemRequest $request): JsonResponse
    {
        try {
            $tenantId = $this->requireTenantId($request);
            if ($tenantId instanceof JsonResponse) {
                return $tenantId;
            }

            $cart = $this->resolveCart($request);
            $data = $request->validated();

            $item = $this->cartService->addItem(
                $cart,
                (int) $data['variant_id'],
                (int) ($data['quantity'] ?? 1),
            );

            $result = $this->cartService->consumeAddResult();

            $statusCode = $result->wasCreated ? 201 : 200;
            $message = $result->adjustment !== null
                ? __('cart::app.cart-item.quantity-adjusted')
                : __('cart::app.cart-item.added');

            $payload = ['item' => new CartItemResource($item)];
            if ($result->adjustment !== null) {
                $payload['meta'] = [
                    'quantity_adjusted' => $result->adjustment,
                    'inventory_checked' => $result->inventoryChecked,
                ];
            }

            return $this->successResponse($payload, $message, $statusCode);
        } catch (CartItemNotFoundException $e) {
            return $this->errorResponse([], __('cart::app.cart-item.not-found'), 404);
        } catch (NewPurchasesUnavailableException|StorefrontMaintenanceException $e) {
            return $this->newPurchasesUnavailable($e);
        } catch (Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('basemodule::app.something-went-wrong'), 422);
        }
    }

    /**
     * PUT /api/user/v1/cart/items/{itemId} — update quantity (0 removes).
     */
    public function update(UpdateCartItemRequest $request, int $itemId): JsonResponse
    {
        try {
            $tenantId = $this->requireTenantId($request);
            if ($tenantId instanceof JsonResponse) {
                return $tenantId;
            }

            $userId = (int) Auth::guard('user-api')->id();
            $item = $this->resolveOwnedItem($itemId, $tenantId, $userId);
            if (! $item) {
                throw new CartItemNotFoundException;
            }

            $qty = (int) $request->validated('quantity');
            $updated = $this->cartService->updateItem($item, $qty);

            if ($updated === null) {
                return $this->messageResponse(__('cart::app.cart-item.removed'), true, 200);
            }

            $result = $this->cartService->consumeUpdateResult();
            $message = $result->adjustment !== null
                ? __('cart::app.cart-item.quantity-adjusted')
                : __('cart::app.cart-item.updated');

            $payload = ['item' => new CartItemResource($updated)];
            if ($result->adjustment !== null) {
                $payload['meta'] = [
                    'quantity_adjusted' => $result->adjustment,
                    'inventory_checked' => $result->inventoryChecked,
                ];
            }

            return $this->successResponse($payload, $message);
        } catch (CartItemNotFoundException $e) {
            return $this->errorResponse([], __('cart::app.cart-item.not-found'), 404);
        } catch (NewPurchasesUnavailableException|StorefrontMaintenanceException $e) {
            return $this->newPurchasesUnavailable($e);
        } catch (Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('basemodule::app.something-went-wrong'), 422);
        }
    }

    private function newPurchasesUnavailable(NewPurchasesUnavailableException|StorefrontMaintenanceException $error): JsonResponse
    {
        if ($error instanceof StorefrontMaintenanceException) {
            return $error->render();
        }

        return $this->errorResponse(['code' => NewPurchasesUnavailableException::REASON], $error->getMessage(), 422);
    }

    /**
     * DELETE /api/user/v1/cart/items/{itemId} — remove a line.
     */
    public function destroy(Request $request, int $itemId): JsonResponse
    {
        try {
            $tenantId = $this->requireTenantId($request);
            if ($tenantId instanceof JsonResponse) {
                return $tenantId;
            }

            $userId = (int) Auth::guard('user-api')->id();
            $item = $this->resolveOwnedItem($itemId, $tenantId, $userId);
            if (! $item) {
                throw new CartItemNotFoundException;
            }

            $this->cartService->removeItem($item);

            return $this->messageResponse(__('cart::app.cart-item.removed'), true, 200);
        } catch (CartItemNotFoundException $e) {
            return $this->errorResponse([], __('cart::app.cart-item.not-found'), 404);
        } catch (Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    /**
     * POST /api/user/v1/cart/coupon — apply a coupon to the buyer's cart.
     */
    public function applyCoupon(ApplyCouponRequest $request): JsonResponse
    {
        try {
            $tenantId = $this->requireTenantId($request);
            if ($tenantId instanceof JsonResponse) {
                return $tenantId;
            }

            $cart = $this->resolveCart($request);
            $cart = $this->cartService->applyCoupon($cart, (string) $request->validated('code'));

            return $this->successResponse(new CartResource($cart));
        } catch (CouponRejectedException $e) {
            return $this->errorResponse(['reason_code' => $e->reason->value], $e->getMessage(), 422);
        } catch (FeatureUnavailableException $e) {
            return $this->errorResponse([], __('cart::app.cart.coupon-unavailable'), 422);
        } catch (Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('basemodule::app.something-went-wrong'), 422);
        }
    }

    /**
     * DELETE /api/user/v1/cart/coupon — remove the applied coupon.
     */
    public function removeCoupon(Request $request): JsonResponse
    {
        try {
            $tenantId = $this->requireTenantId($request);
            if ($tenantId instanceof JsonResponse) {
                return $tenantId;
            }

            $cart = $this->resolveCart($request);
            $cart = $this->cartService->removeCoupon($cart);

            return $this->successResponse(new CartResource($cart));
        } catch (FeatureUnavailableException $e) {
            return $this->errorResponse([], __('cart::app.cart.coupon-unavailable'), 422);
        } catch (Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('basemodule::app.something-went-wrong'), 422);
        }
    }

    /**
     * POST /api/user/v1/cart/shipping-estimate — estimate shipping (lazy port).
     */
    public function shippingEstimate(ShippingEstimateRequest $request): JsonResponse
    {
        try {
            $tenantId = $this->requireTenantId($request);
            if ($tenantId instanceof JsonResponse) {
                return $tenantId;
            }

            $cart = $this->resolveCart($request);
            $methods = $this->cartService->estimateShipping($cart, (array) $request->validated('address'));

            if (empty($methods)) {
                return $this->successResponse([], __('cart::app.cart.estimates-empty'), 200);
            }

            return $this->successResponse($methods, __('cart::app.cart.shipping-estimates'));
        } catch (FeatureUnavailableException $e) {
            return $this->errorResponse([], __('cart::app.cart.shipping-unavailable'), 422);
        } catch (Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('basemodule::app.something-went-wrong'), 422);
        }
    }

    public function applyGiftCard(ApplyGiftCardRequest $request): JsonResponse
    {
        $tenantId = $this->requireTenantId($request);
        if ($tenantId instanceof JsonResponse) {
            return $tenantId;
        }

        $data = $request->validated();
        $cart = $this->resolveCart($request);
        $requestedAmount = isset($data['requested_amount']) ? (string) $data['requested_amount'] : null;
        $application = isset($data['public_id'])
            ? $this->cartService->applyOwnedGiftCard($cart, $data['public_id'], $requestedAmount)
            : $this->cartService->applyGiftCard($cart, $data['code'], $requestedAmount);

        return $this->successResponse($application, '', 201);
    }

    public function removeGiftCard(Request $request, int $applicationId): JsonResponse
    {
        $tenantId = $this->requireTenantId($request);
        if ($tenantId instanceof JsonResponse) {
            return $tenantId;
        }
        $this->cartService->removeGiftCard($this->resolveCart($request), $applicationId);

        return $this->messageResponse(__('giftcard::app.removed'));
    }

    public function previewLoyalty(PreviewLoyaltyRedemptionRequest $request): JsonResponse
    {
        $tenantId = $this->requireTenantId($request);
        if ($tenantId instanceof JsonResponse) {
            return $tenantId;
        }
        try {
            return $this->successResponse($this->cartService->previewLoyalty($this->resolveCart($request), (int) $request->integer('points_requested')));
        } catch (\Throwable $e) {
            return $this->errorResponse([$e->getMessage()], __('basemodule::app.something-went-wrong'), 422);
        }
    }

    public function applyLoyalty(ApplyLoyaltyRedemptionRequest $request): JsonResponse
    {
        $tenantId = $this->requireTenantId($request);
        if ($tenantId instanceof JsonResponse) {
            return $tenantId;
        }
        try {
            return $this->successResponse($this->cartService->applyLoyalty(
                $this->resolveCart($request),
                (int) $request->integer('points_requested'),
                $request->string('idempotency_key')->toString(),
                $request->string('policy_checksum')->toString()
            ), '', 201);
        } catch (\Throwable $e) {
            return $this->errorResponse([$e->getMessage()], __('basemodule::app.something-went-wrong'), 422);
        }
    }

    public function removeLoyalty(Request $request): JsonResponse
    {
        $tenantId = $this->requireTenantId($request);
        if ($tenantId instanceof JsonResponse) {
            return $tenantId;
        }
        try {
            $this->cartService->removeLoyalty($this->resolveCart($request));

            return $this->messageResponse(__('loyalty::app.reservation_not_active'));
        } catch (\Throwable $e) {
            return $this->errorResponse([$e->getMessage()], __('basemodule::app.something-went-wrong'), 422);
        }
    }
}
