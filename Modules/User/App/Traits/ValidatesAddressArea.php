<?php

declare(strict_types=1);

namespace Modules\User\App\Traits;

use Modules\Area\App\Models\City;
use Modules\Area\App\Models\Country;
use Modules\Area\App\Models\State;

/**
 * DATA-001 — shared Area-existence/active/hierarchy validation for the
 * self-service address FormRequests. country_id -> state_id -> city_id must
 * form a valid, active chain; a partial/mismatched chain is rejected rather
 * than silently persisted.
 */
trait ValidatesAddressArea
{
    protected function areaRules(array $area): array
    {
        return [
            'country_id' => [
                'nullable',
                'integer',
                function ($attribute, $value, $fail) {
                    if ($value === null) {
                        return;
                    }

                    if (! Country::query()->where('id', $value)->where('is_active', 1)->exists()) {
                        $fail(__('user::app.users.addresses.validation.invalid_country'));
                    }
                },
            ],
            'state_id' => [
                'nullable',
                'integer',
                function ($attribute, $value, $fail) use ($area) {
                    if ($value === null) {
                        return;
                    }

                    $countryId = $area['country_id'] ?? null;
                    $state = State::query()->where('id', $value)->where('is_active', 1)->first();

                    if (! $state) {
                        $fail(__('user::app.users.addresses.validation.invalid_state'));

                        return;
                    }

                    if ($countryId !== null && (int) $state->country_id !== (int) $countryId) {
                        $fail(__('user::app.users.addresses.validation.state_country_mismatch'));
                    }
                },
            ],
            'city_id' => [
                'nullable',
                'integer',
                function ($attribute, $value, $fail) use ($area) {
                    if ($value === null) {
                        return;
                    }

                    $countryId = $area['country_id'] ?? null;
                    $stateId = $area['state_id'] ?? null;
                    $city = City::query()->where('id', $value)->where('is_active', 1)->first();

                    if (! $city) {
                        $fail(__('user::app.users.addresses.validation.invalid_city'));

                        return;
                    }

                    if ($stateId !== null && (int) $city->state_id !== (int) $stateId) {
                        $fail(__('user::app.users.addresses.validation.city_state_mismatch'));

                        return;
                    }

                    if ($countryId !== null && (int) $city->country_id !== (int) $countryId) {
                        $fail(__('user::app.users.addresses.validation.city_country_mismatch'));
                    }
                },
            ],
        ];
    }
}
