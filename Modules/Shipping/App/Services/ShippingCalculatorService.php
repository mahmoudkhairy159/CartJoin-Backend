<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Services;

use Illuminate\Support\Collection;
use Modules\Area\App\Models\City;
use Modules\Area\App\Models\Country;
use Modules\Area\App\Models\State;
use Modules\Cart\App\Contracts\ShippingEstimatorInterface;
use Modules\Cart\App\Models\Cart;
use Modules\Order\App\Contracts\OrderAddressShippingEligibilityInterface;
use Modules\Shipping\App\Contracts\ShippingCalculatorServiceInterface;
use Modules\Shipping\App\DTOs\ShippingOption;
use Modules\Shipping\App\Enums\ShippingMethodType;
use Modules\Shipping\App\Models\ShippingMethod;
use Modules\Shipping\App\Models\ShippingZone;
use Modules\Shipping\App\Repositories\ShippingZoneRepository;

/**
 * Resolves shipping zones for a destination address and computes per-method
 * rates.
 *
 * Implements BOTH:
 *   - ShippingCalculatorServiceInterface (the Shipping module's own contract).
 *   - Modules\Cart\App\Contracts\ShippingEstimatorInterface (Cart's lazy port)
 *     — estimate() adapts the internal results into Cart's
 *     [{method, rate, eta}] shape.
 *
 * Bound in ShippingServiceProvider so cart-time estimates work end-to-end.
 */
class ShippingCalculatorService implements ShippingCalculatorServiceInterface, ShippingEstimatorInterface, OrderAddressShippingEligibilityInterface
{
    public function __construct(
        private readonly ShippingZoneRepository $zoneRepository,
    ) {}

    /**
     * Map of address-key → [morph-alias, model-class] probed in order during
     * zone resolution. The model class is what shipping_zone_regions stores
     * in regionable_type (no morph map is registered, so the FQCN is the
     * stored key) — resolveZoneForRegion must be queried with it, not the
     * short alias, or every zone lookup misses.
     */
    protected const RESOLUTION_MAP = [
        'city_id' => ['city', City::class],
        'state_id' => ['state', State::class],
        'country_id' => ['country', Country::class],
    ];

    public function resolveZone(int $tenantId, array $address): ?ShippingZone
    {
        foreach (config('shipping.resolution_order', ['city', 'state', 'country']) as $level) {
            $lookup = $this->lookupForLevel($level);
            if ($lookup === null) {
                continue;
            }

            [$key, $alias] = $lookup;
            $regionId = $address[$key] ?? null;

            if (! $regionId) {
                continue;
            }

            $zone = $this->zoneRepository->resolveZoneForRegion(
                $tenantId,
                self::RESOLUTION_MAP[$key][1],
                $regionId,
            );

            if ($zone) {
                return $zone;
            }
        }

        return null;
    }

    public function getAvailableMethods(int $tenantId, array $address, string|float $cartSubtotal, float $cartWeight = 0): array
    {
        // Callers hand us either id keys or name strings (Cart estimate vs
        // checkout billing) — normalize here so resolveZone always sees ids.
        $zone = $this->resolveZone($tenantId, $this->normalizeAddress($address));

        return $zone === null ? [] : $this->methodsForZone($zone, $cartSubtotal, $cartWeight);
    }

    private function methodsForZone(ShippingZone $zone, string|float $cartSubtotal, float $cartWeight): array
    {
        $options = [];

        $zone->methods()
            ->where('is_active', 1)
            ->orderBy('sort_order')
            ->with('rates')
            ->chunk(100, function (Collection $methods) use ($cartSubtotal, $cartWeight, &$options): void {
                foreach ($methods as $method) {
                    $option = $this->calculateRate($method, $cartSubtotal, $cartWeight);
                    if ($option !== null) {
                        $options[] = $option;
                    }
                }
            });

        return $options;
    }

    public function calculateRate(ShippingMethod $method, string|float $cartSubtotal, float $cartWeight = 0): ?ShippingOption
    {
        $method->loadMissing('rates');

        // free / pickup: zero rate, optionally gated by min_order_amount.
        if (in_array($method->type, [ShippingMethodType::FREE, ShippingMethodType::PICKUP], true)) {
            $gate = $method->rates->first();
            if ($gate && $gate->min_order_amount !== null && bccomp((string) $cartSubtotal, (string) $gate->min_order_amount, 2) < 0) {
                return null;
            }

            return new ShippingOption(
                methodId: $method->id,
                methodName: $method->name,
                methodType: $method->type->value,
                rate: '0.00',
                estimatedDays: $method->estimated_days,
                carrier: $method->carrier,
            );
        }

        // flat_rate / weight_based: find the first matching rate rule.
        foreach ($method->rates->sortBy('min_order_amount') as $rate) {
            if (! $this->rateMatchesContext($rate, $method->type, $cartSubtotal, $cartWeight)) {
                continue;
            }
            // $method->type is the ShippingMethodType enum here (free/pickup
            // returned earlier); rateMatchesContext compares against the enum.

            return new ShippingOption(
                methodId: $method->id,
                methodName: $method->name,
                methodType: $method->type->value,
                rate: $rate->is_free ? '0.00' : (string) $rate->rate,
                estimatedDays: $method->estimated_days,
                carrier: $method->carrier,
            );
        }

        return null;
    }

    // ---------------------------------------------------------------------
    // ShippingEstimatorInterface (Cart binding)
    // ---------------------------------------------------------------------

    /**
     * Cart's lazy port. Returns [{method, rate, eta}] for the cart given a
     * destination address. Empty array when no zone matches.
     *
     * @param  array{country?: string, region?: string, city?: ?string, postal_code?: ?string}  $address
     */
    public function estimate(Cart $cart, array $address): array
    {
        // Normalize Cart's address shape (country/state/city as strings or
        // ids) to the {country_id, state_id, city_id} shape the resolver
        // expects. Accept both id keys and shorthand.
        $zone = $this->resolveZone((int) $cart->tenant_id, $this->normalizeAddress($address));
        if ($zone === null) {
            return [];
        }

        $subtotal = (string) ($cart->subtotal ?? '0.00');
        $weight = $this->computeCartWeight($cart);
        $options = $this->methodsForZone($zone, $subtotal, $weight);

        return array_map(fn (ShippingOption $option): array => [
            ...$option->toEstimatorArray(),
            'rate_context' => ['zone_id' => (int) $zone->id, 'subtotal' => $subtotal, 'weight' => $weight],
        ], $options);
    }

    public function assertSameService(int $tenantId, array $original, array $address, array $selection): void
    {
        $context = $selection['rate_context'] ?? null;
        $moneyPattern = '/^\d+(?:\.\d{1,2})?$/';
        abort_unless(is_array($context) && is_int($context['zone_id'] ?? null) && is_int($selection['id'] ?? null)
            && preg_match($moneyPattern, (string) ($context['subtotal'] ?? '')) === 1
            && preg_match($moneyPattern, (string) ($selection['cost'] ?? '')) === 1
            && (is_float($context['weight'] ?? null) || is_int($context['weight'] ?? null))
            && is_finite((float) $context['weight']) && $context['weight'] >= 0,
            409, __('order::amendments.address-quote-unavailable'));

        $originalIds = $this->verifiedAddressIds($original);
        $correctedIds = $this->verifiedAddressIds($address);
        $originalZone = $this->resolveZone($tenantId, $originalIds);
        $correctedZone = $this->resolveZone($tenantId, $correctedIds);
        abort_unless($originalIds['country_id'] === $correctedIds['country_id']
            && $originalZone?->id === $context['zone_id'] && $correctedZone?->id === $context['zone_id'],
            409, __('order::amendments.address-service-changed'));

        $options = $this->methodsForZone($correctedZone, (string) $context['subtotal'], (float) $context['weight']);
        foreach ($options as $option) {
            if ($option->methodId === $selection['id'] && bccomp($option->rate, (string) $selection['cost'], 2) === 0) {
                return;
            }
        }

        abort(409, __('order::amendments.address-service-changed'));
    }

    private function verifiedAddressIds(array $address): array
    {
        $country = $this->countryIdFrom((string) ($address['country'] ?? ''));
        $state = $country ? $this->stateIdFrom($country, (string) ($address['state'] ?? '')) : null;
        $city = $state ? $this->cityIdFrom($state, (string) ($address['city'] ?? '')) : null;
        abort_unless($country !== null && $state !== null && $city !== null, 409, __('order::amendments.address-unverified'));

        return ['country_id' => $country, 'state_id' => $state, 'city_id' => $city];
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    /**
     * Map a resolution level to its [address-key, morph-alias] tuple.
     *
     * @return array{0: string, 1: string}|null
     */
    protected function lookupForLevel(string $level): ?array
    {
        foreach (self::RESOLUTION_MAP as $key => [$alias, $_]) {
            if ($alias === $level) {
                return [$key, $alias];
            }
        }

        return null;
    }

    /**
     * Does this rate rule apply given the cart subtotal + weight?
     *
     * @param  ShippingMethodType  $methodType  the method's type enum
     */
    protected function rateMatchesContext($rate, ShippingMethodType $methodType, string|float $cartSubtotal, float $cartWeight): bool
    {
        // Subtotal band (applies to flat_rate + weight_based).
        if ($rate->min_order_amount !== null && bccomp((string) $cartSubtotal, (string) $rate->min_order_amount, 2) < 0) {
            return false;
        }
        if ($rate->max_order_amount !== null && bccomp((string) $cartSubtotal, (string) $rate->max_order_amount, 2) > 0) {
            return false;
        }

        // Weight band (weight_based only).
        if ($methodType === ShippingMethodType::WEIGHT_BASED) {
            if ($rate->min_weight !== null && $cartWeight < (float) $rate->min_weight) {
                return false;
            }
            if ($rate->max_weight !== null && $cartWeight > (float) $rate->max_weight) {
                return false;
            }
        }

        return true;
    }

    /**
     * Normalize the varied address shapes (Cart passes country/region/city
     * which may be string codes or ids) into the {country_id, state_id,
     * city_id} shape the zone resolver expects.
     *
     * Accepts both id keys (preferred) and shorthand keys.
     */
    protected function normalizeAddress(array $address): array
    {
        $countryId = $this->resolveAddressId($address, 'country', 'country_id')
            ?? $this->countryIdFrom((string) ($address['country'] ?? ''));
        $stateId = $this->resolveAddressId($address, 'state', 'state_id', 'region')
            ?? ($countryId !== null
                ? $this->stateIdFrom($countryId, (string) ($address['state'] ?? $address['region'] ?? ''))
                : null);
        $cityId = $this->resolveAddressId($address, 'city', 'city_id')
            ?? ($stateId !== null
                ? $this->cityIdFrom($stateId, (string) ($address['city'] ?? ''))
                : null);

        return [
            'country_id' => $countryId,
            'state_id' => $stateId,
            'city_id' => $cityId,
        ];
    }

    /** ISO-2 code or (translated) country name → id. */
    protected function countryIdFrom(string $codeOrName): ?int
    {
        if ($codeOrName === '') {
            return null;
        }

        return Country::query()
            ->where('code', strtoupper($codeOrName))
            ->orWhereHas('translations', fn ($q) => $q->where('name', $codeOrName))
            ->value('id');
    }

    /** Translated state name within a country → id. */
    protected function stateIdFrom(int $countryId, string $name): ?int
    {
        if ($name === '') {
            return null;
        }

        return State::query()
            ->where('country_id', $countryId)
            ->whereHas('translations', fn ($q) => $q->where('name', $name))
            ->value('id');
    }

    /** Translated city name within a state → id. */
    protected function cityIdFrom(int $stateId, string $name): ?int
    {
        if ($name === '') {
            return null;
        }

        return City::query()
            ->where('state_id', $stateId)
            ->whereHas('translations', fn ($q) => $q->where('name', $name))
            ->value('id');
    }

    /**
     * Resolve an address component to an integer id. Accepts id keys first,
     * then shorthand aliases.
     */
    protected function resolveAddressId(array $address, string $short, string ...$aliases): ?int
    {
        foreach ($aliases as $key) {
            if (isset($address[$key]) && is_numeric($address[$key])) {
                return (int) $address[$key];
            }
        }
        if (isset($address[$short]) && is_numeric($address[$short])) {
            return (int) $address[$short];
        }

        return null;
    }

    /**
     * Sum variant weights across the cart's items. Forward-compatible: when
     * variants carry a weight column, this picks it up automatically; today
     * variants lack weight so the result is 0.
     */
    protected function computeCartWeight(Cart $cart): float
    {
        return (float) $cart->items->sum(function ($item): float {
            $variant = $item->variant ?? null;

            return $variant && isset($variant->weight)
                ? (float) $variant->weight * (int) $item->quantity
                : 0.0;
        });
    }
}
