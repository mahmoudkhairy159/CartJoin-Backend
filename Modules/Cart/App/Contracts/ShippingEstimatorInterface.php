<?php

declare(strict_types=1);

namespace Modules\Cart\App\Contracts;

use Modules\Cart\App\Models\Cart;

/**
 * Lazy port for shipping estimation. The Cart module does NOT bind this in
 * its own ServiceProvider — the Shipping module ships the binding when its
 * implementation lands. Until then, CartService resolves it lazily out of
 * the container and throws FeatureUnavailableException on resolution
 * failure, mapping to a 422 "shipping-unavailable" response.
 */
interface ShippingEstimatorInterface
{
    /**
     * Estimate available shipping methods + rates for the cart given a
     * destination address. Returns an empty array when no shipping zone
     * matches the destination (the controller surfaces this as a 200 with
     * a notice, not an error).
     *
     * @param  array{country?: string, region?: string, city?: ?string, postal_code?: ?string}  $address
     * @return array<int, array{method: string, rate: string, eta: ?string}>
     */
    public function estimate(Cart $cart, array $address): array;
}
