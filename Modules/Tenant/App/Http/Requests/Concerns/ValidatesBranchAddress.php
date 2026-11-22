<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Concerns;

use Illuminate\Validation\Rule;
use Modules\Tenant\App\Enums\BranchAddressType;

/**
 * The nested `address` rules shared by the admin and tenant branch requests.
 *
 * `address` is translatable and arrives per locale (`address.en.address`); the
 * remaining columns are language-independent and stay flat on the `address`
 * object:
 *
 * ```json
 * "address": {
 *   "en": { "address": "12 Nile St" },
 *   "ar": { "address": "١٢ شارع النيل" },
 *   "type": 1,
 *   "phone": "+201000000000",
 *   "latitude": 30.0444,
 *   "longitude": 31.2357,
 *   "city_id": 1,
 *   "state_id": 1,
 *   "country_id": 1,
 *   "postal_code": "11511"
 * }
 * ```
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
            'address.type' => ['nullable', 'integer', Rule::in(BranchAddressType::getValues())],
            'address.phone' => ['nullable', 'string', 'max:255'],
            'address.latitude' => ['required', 'numeric', 'between:-90,90'],
            'address.longitude' => ['required', 'numeric', 'between:-180,180'],
            'address.city_id' => ['nullable', 'integer', Rule::exists('cities', 'id')->where(function ($query): void {
                foreach (['state_id', 'country_id'] as $parent) {
                    if ($this->filled('address.'.$parent)) {
                        $query->where($parent, $this->integer('address.'.$parent));
                    }
                }
            })],
            'address.state_id' => ['nullable', 'integer', Rule::exists('states', 'id')->where(function ($query): void {
                if ($this->filled('address.country_id')) {
                    $query->where('country_id', $this->integer('address.country_id'));
                }
            })],
            'address.country_id' => ['nullable', 'integer', 'exists:countries,id'],
            'address.postal_code' => ['nullable', 'string', 'max:255'],
        ];

        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $rules['address.'.$locale] = ['required', 'array'];
            $rules['address.'.$locale.'.address'] = ['required', 'string', 'max:5000'];
        }

        return $rules;
    }
}
