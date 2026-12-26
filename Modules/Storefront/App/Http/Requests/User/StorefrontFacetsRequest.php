<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Requests\User;

use Closure;

class StorefrontFacetsRequest extends StorefrontCurrencyRequest
{
    public function validationData(): array
    {
        $data = parent::validationData();
        if (isset($data['inStock']) && is_string($data['inStock'])) {
            $data['inStock'] = filter_var($data['inStock'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $data['inStock'];
        }

        return $data;
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            // StorefrontCompositionService trims the search term to its 255-character prefix.
            'search' => ['nullable', 'string'],
            'categoryId' => $this->shopIds(),
            'brandId' => $this->shopIds(),
            'vendorId' => $this->shopIds(),
            'minRating' => ['nullable', 'integer', 'between:1,5'],
            'inStock' => ['nullable', 'boolean'],
        ];
    }

    public function filters(): array
    {
        return $this->safe()->except(['currency_id', 'per_page']);
    }

    /** ProductFilter::idList handles single IDs, comma lists and flat arrays, ignoring stray tokens. */
    protected function shopIds(): array
    {
        return ['nullable', static function (string $key, mixed $value, Closure $fail): void {
            if (is_array($value) && (! array_is_list($value) || array_filter($value, 'is_array'))) {
                $fail(__('validation.list', ['attribute' => $key]));
            }
        }];
    }
}
