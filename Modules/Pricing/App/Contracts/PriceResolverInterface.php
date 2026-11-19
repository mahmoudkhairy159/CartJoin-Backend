<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Contracts;

use Modules\Pricing\App\DTOs\PriceContext;
use Modules\Pricing\App\DTOs\PriceQuote;

/**
 * Single server-side choke point for price resolution. Cart, Order, Checkout,
 * Storefront, and Commission all consume this contract — clients never submit
 * trusted totals (spec REQ-017-001).
 */
interface PriceResolverInterface
{
    /**
     * Catalog display quote: pipeline stages 1-3 only
     * (tenant/vendor validation → base + price-list → flash sale).
     * Recalculated from current eligibility and never cached publicly.
     */
    public function forDisplay(PriceContext $ctx, int $variantId): PriceQuote;

    /**
     * Cart/checkout quote: full 6-stage pipeline
     * (base → flash sale → promotion → coupon → tax).
     * Never cached; recalculated on every cart mutation.
     */
    public function forCart(PriceContext $ctx, int $variantId): PriceQuote;
}
