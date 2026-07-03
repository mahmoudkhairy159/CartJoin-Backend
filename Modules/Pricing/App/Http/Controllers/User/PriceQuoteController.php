<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Modules\Pricing\App\Contracts\PriceResolverInterface;
use Modules\Pricing\App\DTOs\PriceContext;
use Modules\Pricing\App\resources\User\PriceQuote\PriceQuoteResource;
use Modules\Product\App\Models\ProductVariant;

class PriceQuoteController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected PriceResolverInterface $priceResolver,
    ) {
        // Public endpoint — no auth middleware enforced. Tenant resolution
        // happens via resolvedTenantId() / X-Tenant-ID header.
    }

    /**
     * GET /api/user/v1/products/{variant}/price-quote?quantity=1&coupon_code=
     *
     * Guests receive the display quote (base + price-list + flash sale, no
     * tax/coupon). Authenticated users with a coupon code receive the full
     * cart quote (6-stage pipeline). Unpublished variant → 404.
     */
    public function show(Request $request, int $variant): JsonResponse
    {
        try {
            $tenantId = $this->resolvedTenantId();
            $currency = (string) config('app.currency', 'USD');

            // Unpublished / wrong-tenant variant → 404.
            $exists = ProductVariant::query()
                ->where('id', $variant)
                ->where('tenant_id', $tenantId)
                ->exists();

            if (! $exists) {
                return $this->errorResponse(
                    [],
                    __('pricing::app.product-price.not-found'),
                    404,
                );
            }

            $userId = Auth::guard('user-api')->id();
            $couponCode = $request->string('coupon_code')->toString() ?: null;

            $ctx = PriceContext::fromRequest(
                request: $request,
                tenantId: $tenantId,
                vendorId: null,
                userId: $userId,
                currency: $currency,
            );

            // Authenticated users always get the full cart quote (promotion + coupon + tax).
            // CouponStage handles missing coupon codes gracefully by returning early.
            // Guests get the display quote only (base + price-list + flash sale, no tax).
            $quote = $userId
                ? $this->priceResolver->forCart($ctx, $variant)
                : $this->priceResolver->forDisplay($ctx, $variant);

            $resource = (new PriceQuoteResource($quote))->additional([
                'quantity' => $ctx->quantity,
                'resolved_for' => $userId ? 'cart' : 'display',
            ]);

            return $this->successResponse($resource);
        } catch (\Exception $e) {
            Log::error('PriceQuoteController: failed to resolve price quote', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500,
            );
        }
    }

    /**
     * Resolve tenant from any authenticated guard; fall back to the
     * X-Tenant-ID header for guest access.
     */
    protected function resolvedTenantId(): int
    {
        foreach (['user-api', 'tenant-api', 'vendor-api'] as $guard) {
            if (Auth::guard($guard)->check()) {
                $tenantId = Auth::guard($guard)->user()->tenant_id;
                abort_if($tenantId === null, 401);

                return (int) $tenantId;
            }
        }

        // Guest fallback: X-Tenant-ID header.
        $headerTenant = request()->header('X-Tenant-ID');
        if ($headerTenant) {
            return (int) $headerTenant;
        }

        abort(401);
    }
}
