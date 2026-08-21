<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Concerns;

/**
 * The nested `address` rules shared by the admin and tenant branch requests.
 *
 * `address` and `label` are translatable and arrive per locale
 * (`address.en.address`); the coordinates are language-independent and stay
 * flat on the `address` object:
 *
 * ```json
 * "address": {
 *   "en": { "address": "12 Nile St", "label": "Main Store" },
 *   "ar": { "address": "١٢ شارع النيل", "label": "المتجر الرئيسي" },
 *   "latitude": 30.0444,
 *   "longitude": 31.2357
 * }
 * ```
 *
 * The remaining address columns (`type`, `phone`, `postal_code`, `city_id`,
 * `state_id`, `country_id`) are deliberately not accepted from either surface —
 * they are populated by other flows and are read-only here.
 */
trait ValidatesBranchAddress
{
    /**
     * @return array<string, array<int, mixed>>
     */
    protected function branchAddressRules(): array
    {
        $rules = [
            'address' => ['required', 'array'],
            'address.latitude' => ['required', 'numeric', 'between:-90,90'],
            'address.longitude' => ['required', 'numeric', 'between:-180,180'],
        ];

        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $rules['address.'.$locale] = ['required', 'array'];
            $rules['address.'.$locale.'.address'] = ['required', 'string', 'max:5000'];
            $rules['address.'.$locale.'.label'] = ['nullable', 'string', 'max:255'];
        }

        return $rules;
    }
}
