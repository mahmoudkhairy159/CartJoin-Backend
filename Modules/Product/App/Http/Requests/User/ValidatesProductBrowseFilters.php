<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\User;

use Closure;
use Illuminate\Validation\Rule;
use Modules\Currency\App\Support\CatalogCurrency;

trait ValidatesProductBrowseFilters
{
    public function validationData(): array
    {
        $data = parent::validationData();
        if (isset($data['inStock']) && is_string($data['inStock'])) {
            $data['inStock'] = filter_var($data['inStock'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $data['inStock'];
        }

        return $data;
    }

    protected function browseFilters(): array
    {
        return [
            'search' => ['nullable', 'string'],
            'categoryId' => $this->shopIds(),
            'brandId' => $this->shopIds(),
            'vendorId' => $this->shopIds(),
            'inStock' => ['nullable', 'boolean'],
        ];
    }

    protected function productOrdering(): array
    {
        // CatalogCurrency::bounds accepts a plain amount with up to two fractional digits.
        $price = ['nullable', 'regex:'.CatalogCurrency::PRICE_FORMAT];

        return [
            'minPrice' => $price,
            'maxPrice' => $price,
            'sort' => ['nullable', 'string', Rule::in(['relevance', 'price_asc', 'price_desc', 'newest', 'popular'])],
        ];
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
