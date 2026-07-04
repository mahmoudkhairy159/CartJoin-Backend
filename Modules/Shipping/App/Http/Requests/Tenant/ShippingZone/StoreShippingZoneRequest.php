<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Requests\Tenant\ShippingZone;

use Illuminate\Validation\Rule;
use Modules\Area\App\Models\City;
use Modules\Area\App\Models\Country;
use Modules\Area\App\Models\State;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreShippingZoneRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'regions' => ['sometimes', 'array'],
            'regions.*.regionable_type' => ['required_with:regions', 'string', Rule::in(['country', 'state', 'city'])],
            'regions.*.regionable_id' => ['required_with:regions', 'integer'],
        ];
    }

    public function messages(): array
    {
        return [
            'regions.*.regionable_type.in' => __('shipping::app.errors.invalid-regionable'),
        ];
    }

    /**
     * Validate that each region references an existing area entity.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $regions = $this->input('regions', []);
            $map = [
                'country' => Country::class,
                'state' => State::class,
                'city' => City::class,
            ];

            foreach ($regions as $i => $region) {
                $type = $region['regionable_type'] ?? null;
                $id = $region['regionable_id'] ?? null;

                if (! $type || ! $id || ! isset($map[$type])) {
                    continue;
                }

                $model = $map[$type];
                if (! $model::whereKey($id)->exists()) {
                    $validator->errors()->add(
                        "regions.{$i}.regionable_id",
                        __('shipping::app.errors.invalid-regionable')
                    );
                }
            }
        });
    }
}
