<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Coupon\App\Contracts\CouponPriceResolverInterface;
use Modules\Coupon\App\DTOs\CouponCartContext;
use Modules\Coupon\App\Http\Requests\User\Coupon\ApplyCouponRequest;

/**
 * Storefront surface: "will this code work on my cart, and if not, why?"
 * (REQ-042-002's customer-facing half).
 *
 * This endpoint is read-only — it validates and quotes, it does not redeem.
 * Redemption happens at order placement through
 * CouponRedemptionServiceInterface, and eligibility is re-evaluated there:
 * a quote from this endpoint is never trusted as authorisation to discount
 * (documentation/modules/coupon.md — "always re-validated at checkout").
 */
class CouponController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected CouponPriceResolverInterface $resolver
    ) {
        Auth::setDefaultDriver('user-api');

        $this->middleware('auth:user-api');
    }

    public function apply(ApplyCouponRequest $request): JsonResponse
    {
        try {
            $user = Auth::guard('user-api')->user();
            $tenantId = app(TenantContextInterface::class)->id();

            if ($tenantId === null) {
                return $this->errorResponse([], __('coupon::app.coupons.not-found'), 404);
            }

            $result = $this->resolver->resolveForCart(
                strtoupper(trim((string) $request->validated('code'))),
                new CouponCartContext(
                    // tenant and user come from the guard, never the body
                    // (constitution Principle I).
                    tenantId: (int) $tenantId,
                    userId: (int) $user->id,
                    subtotal: bcadd((string) $request->validated('subtotal'), '0', 2),
                    shippingTotal: bcadd((string) ($request->validated('shipping_total') ?? '0'), '0', 2),
                    productIds: array_map('intval', (array) ($request->validated('product_ids') ?? [])),
                    categoryIds: array_map('intval', (array) ($request->validated('category_ids') ?? [])),
                    hasExistingDiscount: (bool) ($request->validated('has_existing_discount') ?? false),
                    evaluatedAt: now(),
                ),
            );

            // An ineligible coupon is a successful evaluation with a negative
            // verdict, not a server error — the storefront renders
            // `reason_code` to tell the customer exactly what went wrong.
            return $this->successResponse(
                $result->toArray(),
                $result->eligible
                    ? __('coupon::app.coupons.applied-successfully')
                    : (string) $result->reason?->label(),
            );
        } catch (\Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('basemodule::app.something-went-wrong'), 500);
        }
    }
}
