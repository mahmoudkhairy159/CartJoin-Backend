<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

use Modules\Shipping\App\DTOs\ShippingOption;
use Modules\Shipping\App\Models\ShippingMethod;
use Modules\Shipping\App\Models\ShippingZone;

/**
 * Zone resolution + rate calculation. The Shipping module's own contract.
 *
 * ShippingCalculatorService ADDITIONALLY implements Modules\Cart\App\Contracts\
 * ShippingEstimatorInterface (the estimate() method adapts these results into
 * Cart's [{method, rate, eta}] shape) — bound in ShippingServiceProvider so
 * cart-time estimates work end-to-end.
 */
interface ShippingCalculatorServiceInterface
{
    /**
     * Resolve the first active zone for the tenant matching the destination
     * address. Probes city → state → country (configurable order) and
     * returns null when no zone matches.
     *
     * @param  array{country_id?: ?int, state_id?: ?int, city_id?: ?int}  $address
     */
    public function resolveZone(int $tenantId, array $address): ?ShippingZone;

    /**
     * All active methods for the resolved zone with a computed rate per
     * method, filtered by cart subtotal + weight bands.
     *
     * @return array<int, ShippingOption>
     */
    public function getAvailableMethods(int $tenantId, array $address, string|float $cartSubtotal, float $cartWeight = 0): array;

    /**
     * Compute the rate for a single method given the cart context.
     * Returns null when no rate rule matches (method excluded).
     */
    public function calculateRate(ShippingMethod $method, string|float $cartSubtotal, float $cartWeight = 0): ?ShippingOption;
}
