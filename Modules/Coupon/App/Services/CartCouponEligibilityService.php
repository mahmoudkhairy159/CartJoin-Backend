<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\Cart\App\Contracts\CouponEligibilityInterface;
use Modules\Cart\App\Models\Cart;
use Modules\Coupon\App\Contracts\CouponPriceResolverInterface;
use Modules\Coupon\App\DTOs\CouponCartContext;
use Modules\Coupon\App\Repositories\CouponRepository;

/**
 * Coupon's implementation of Cart's lazy coupon port.
 *
 * Cart declares CouponEligibilityInterface but deliberately does NOT bind it
 * ("the Coupon module ships the binding when its implementation lands" —
 * Modules/Cart/App/Contracts/CouponEligibilityInterface). Until now nothing
 * bound it, so every applyCoupon() call failed with a 422
 * "coupon-unavailable". This class closes that gap; the binding is
 * registered in CouponServiceProvider.
 *
 * All rules are delegated to CouponPriceResolverInterface — this adapter only
 * translates a Cart into the resolver's scalar context.
 */
class CartCouponEligibilityService implements CouponEligibilityInterface
{
    public function __construct(
        private readonly CouponPriceResolverInterface $resolver,
        private readonly CouponRepository $couponRepository,
    ) {}

    /**
     * Cart only needs "is there a coupon with this code in this tenant" to
     * stamp cart.coupon_id; the eligibility verdict comes from
     * computeDiscount(), which runs the full rulebook.
     */
    public function findValidByCode(int $tenantId, string $code)
    {
        return $this->couponRepository->findByTenantAndCode(
            $tenantId,
            strtoupper(trim($code)),
        );
    }

    /**
     * The coupon discount for this cart as a decimal string. An ineligible
     * coupon yields "0.00" rather than an exception — Cart folds the value
     * into discount_total and a zero contribution is the correct
     * representation of "code present but not applicable".
     */
    public function computeDiscount(Cart $cart): string
    {
        $code = $cart->coupon_code;

        if ($code === null || $code === '') {
            return '0.00';
        }

        $result = $this->resolver->resolveForCart(
            strtoupper(trim((string) $code)),
            $this->contextFor($cart),
        );

        return $result->totalDiscountAmount();
    }

    private function contextFor(Cart $cart): CouponCartContext
    {
        [$productIds, $categoryIds] = $this->cartCatalogIds($cart);

        return new CouponCartContext(
            tenantId: (int) $cart->tenant_id,
            userId: $cart->user_id !== null ? (int) $cart->user_id : null,
            subtotal: $this->decimal($cart->subtotal),
            shippingTotal: $this->decimal($cart->shipping_total),
            productIds: $productIds,
            categoryIds: $categoryIds,
            // Line-level discounts already applied by the Pricing pipeline
            // (flash sale, promotion) make this cart "already discounted".
            hasExistingDiscount: bccomp($this->decimal($cart->discount_total), '0.00', 2) > 0,
            evaluatedAt: now(),
        );
    }

    /**
     * Distinct product and category ids behind the cart's variants, resolved
     * in two queries for the whole cart rather than per line (plan.md's
     * no-N+1 constraint).
     *
     * @return array{0: int[], 1: int[]}
     */
    private function cartCatalogIds(Cart $cart): array
    {
        $variantIds = $cart->items()->pluck('variant_id')->filter()->unique()->all();

        if ($variantIds === []) {
            return [[], []];
        }

        $productIds = DB::table('product_variants')
            ->whereIn('id', $variantIds)
            ->where('tenant_id', $cart->tenant_id)
            ->pluck('product_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($productIds === []) {
            return [[], []];
        }

        $categoryIds = DB::table('product_category')
            ->join('products', 'products.id', '=', 'product_category.product_id')
            ->whereIn('product_id', $productIds)
            ->where('products.tenant_id', $cart->tenant_id)
            ->pluck('product_category.category_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        return [$productIds, $categoryIds];
    }

    private function decimal(mixed $value): string
    {
        return bcadd((string) ($value ?? '0'), '0', 2);
    }
}
