<?php

declare(strict_types=1);

namespace Modules\Wishlist\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Settings\App\Exceptions\FeatureUnavailableException;
use Modules\Subscription\App\Exceptions\NewPurchasesUnavailableException;
use Modules\Wishlist\App\Contracts\WishlistServiceInterface;
use Modules\Wishlist\App\Exceptions\WishlistItemNotFoundException;
use Modules\Wishlist\App\Http\Requests\User\Wishlist\StoreWishlistItemRequest;
use Modules\Wishlist\App\Models\Wishlist;
use Modules\Wishlist\App\resources\User\Wishlist\WishlistResource;

class WishlistController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected WishlistServiceInterface $wishlistService,
        private readonly TenantContextInterface $tenantContext,
    ) {
        Auth::setDefaultDriver('user-api');

        $this->middleware('auth:user-api');
    }

    /**
     * Resolve the tenant id from the storefront context (X-Tenant-Id header),
     * never from the request body. Returns null when unresolved.
     */
    protected function resolveTenantId(Request $request): ?int
    {
        return $this->tenantContext->id();
    }

    /**
     * Resolve (or create) the buyer's wishlist for the resolved tenant.
     */
    protected function resolveWishlist(Request $request): Wishlist
    {
        $tenantId = $this->resolveTenantId($request);
        $userId = (int) Auth::guard('user-api')->id();

        return $this->wishlistService->getOrCreateForUser($userId, $tenantId);
    }

    /**
     * GET /api/user/v1/wishlist — list with items (availability badge per item).
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $tenantId = $this->resolveTenantId($request);
            if ($tenantId === null) {
                return $this->errorResponse([], __('wishlist::app.wishlist.tenant-missing'), 422);
            }

            $wishlist = $this->resolveWishlist($request);
            $wishlist = $this->wishlistService->list($wishlist);

            return $this->successResponse(new WishlistResource($wishlist));
        } catch (Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    /**
     * POST /api/user/v1/wishlist/items — idempotent add.
     */
    public function store(StoreWishlistItemRequest $request): JsonResponse
    {
        try {
            $tenantId = $this->resolveTenantId($request);
            if ($tenantId === null) {
                return $this->errorResponse([], __('wishlist::app.wishlist.tenant-missing'), 422);
            }

            $wishlist = $this->resolveWishlist($request);
            $this->wishlistService->addItem(
                $wishlist,
                (int) $request->validated('variant_id'),
            );

            $statusCode = 200;
            $message = __('wishlist::app.wishlist.items.added');

            // Return the whole refreshed wishlist (like the cart endpoints do)
            // so the client store can swap it in wholesale — a bare item here
            // wiped the client's items list after every save.
            $wishlist = $this->wishlistService->list($wishlist);

            return $this->successResponse(new WishlistResource($wishlist), $message, $statusCode);
        } catch (WishlistItemNotFoundException $e) {
            return $this->errorResponse([], $e->getMessage(), 404);
        } catch (FeatureUnavailableException $e) {
            throw $e;
        } catch (Exception $e) {
            return $this->errorResponse([$e->getMessage()], $e->getMessage(), 422);
        }
    }

    /**
     * DELETE /api/user/v1/wishlist/items/{variantId} — remove.
     */
    public function destroy(Request $request, int $variantId): JsonResponse
    {
        try {
            $tenantId = $this->resolveTenantId($request);
            if ($tenantId === null) {
                return $this->errorResponse([], __('wishlist::app.wishlist.tenant-missing'), 422);
            }

            $wishlist = $this->resolveWishlist($request);
            $this->wishlistService->removeItem($wishlist, $variantId);

            // Whole refreshed wishlist back to the client (same contract as store).
            $wishlist = $this->wishlistService->list($wishlist);

            return $this->successResponse(new WishlistResource($wishlist), __('wishlist::app.wishlist.items.removed'), 200);
        } catch (WishlistItemNotFoundException $e) {
            return $this->errorResponse([], $e->getMessage(), 404);
        } catch (Exception $e) {
            return $this->errorResponse([$e->getMessage()], $e->getMessage(), 500);
        }
    }

    /**
     * POST /api/user/v1/wishlist/items/{variantId}/move-to-cart — move (qty = 1).
     */
    public function moveToCart(Request $request, int $variantId): JsonResponse
    {
        try {
            $tenantId = $this->resolveTenantId($request);
            if ($tenantId === null) {
                return $this->errorResponse([], __('wishlist::app.wishlist.tenant-missing'), 422);
            }

            $wishlist = $this->resolveWishlist($request);
            $this->wishlistService->moveToCart($wishlist, $variantId);

            return $this->messageResponse(__('wishlist::app.wishlist.items.moved-to-cart'), true, 200);
        } catch (WishlistItemNotFoundException $e) {
            // not-found → 404 (typed check, locale-independent)
            return $this->errorResponse([], $e->getMessage(), 404);
        } catch (NewPurchasesUnavailableException $e) {
            return $this->errorResponse(['code' => NewPurchasesUnavailableException::REASON], $e->getMessage(), 422);
        } catch (Exception $e) {
            // unavailable / cart failure → 422
            return $this->errorResponse([$e->getMessage()], $e->getMessage(), 422);
        }
    }
}
