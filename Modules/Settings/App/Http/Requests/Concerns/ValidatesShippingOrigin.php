<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Requests\Concerns;

use Illuminate\Contracts\Validation\Validator;
use Modules\Area\App\Models\City;
use Modules\Area\App\Models\State;

/**
 * Cross-field rules for the `shipping_origin_*` trio, shared by the Admin and
 * Tenant settings update requests.
 *
 * The trio is validated as a UNIT rather than key-by-key. A partial write
 * (say, only a new city) would otherwise have to be checked against the
 * currently-stored country/state, which means the request would need to load
 * the tenant's row and reason about which values are "old" — easy to get
 * subtly wrong, and invisible to the caller when it is. Requiring all three
 * together makes the stored chain consistent by construction: a caller either
 * sets the whole origin or clears the whole origin.
 *
 * Hierarchy enforced: state belongs to country, city belongs to state (and to
 * the same country).
 */
trait ValidatesShippingOrigin
{
    private const ORIGIN_KEYS = [
        'shipping_origin_country_id',
        'shipping_origin_state_id',
        'shipping_origin_city_id',
    ];

    protected function validateShippingOrigin(Validator $validator): void
    {
        $payload = $this->all();

        $present = array_values(array_filter(
            self::ORIGIN_KEYS,
            static fn (string $key): bool => array_key_exists($key, $payload)
        ));

        if ($present === []) {
            return;
        }

        $missing = array_diff(self::ORIGIN_KEYS, $present);

        if ($missing !== []) {
            foreach ($missing as $key) {
                $validator->errors()->add(
                    $key,
                    __('settings::app.validation.shipping-origin-incomplete')
                );
            }

            return;
        }

        $countryId = $payload['shipping_origin_country_id'];
        $stateId = $payload['shipping_origin_state_id'];
        $cityId = $payload['shipping_origin_city_id'];

        // Clearing the origin: all three must go together.
        if ($countryId === null || $countryId === '') {
            foreach (['shipping_origin_state_id', 'shipping_origin_city_id'] as $key) {
                if ($payload[$key] !== null && $payload[$key] !== '') {
                    $validator->errors()->add(
                        $key,
                        __('settings::app.validation.shipping-origin-orphan')
                    );
                }
            }

            return;
        }

        if ($stateId === null || $stateId === '' || $cityId === null || $cityId === '') {
            foreach (['shipping_origin_state_id', 'shipping_origin_city_id'] as $key) {
                if ($payload[$key] === null || $payload[$key] === '') {
                    $validator->errors()->add(
                        $key,
                        __('settings::app.validation.shipping-origin-incomplete')
                    );
                }
            }

            return;
        }

        // Per-key `exists:` rules already ran; if either id is bogus the
        // relationship check below would report a confusing second error, so
        // bail and let the existing 422 stand.
        if ($validator->errors()->hasAny(self::ORIGIN_KEYS)) {
            return;
        }

        $state = State::query()->select(['id', 'country_id'])->find($stateId);

        if ($state !== null && (int) $state->country_id !== (int) $countryId) {
            $validator->errors()->add(
                'shipping_origin_state_id',
                __('settings::app.validation.state-not-in-country')
            );
        }

        $city = City::query()->select(['id', 'state_id', 'country_id'])->find($cityId);

        if ($city !== null && (int) $city->state_id !== (int) $stateId) {
            $validator->errors()->add(
                'shipping_origin_city_id',
                __('settings::app.validation.city-not-in-state')
            );
        }

        if ($city !== null && (int) $city->country_id !== (int) $countryId) {
            $validator->errors()->add(
                'shipping_origin_city_id',
                __('settings::app.validation.city-not-in-country')
            );
        }
    }
}
