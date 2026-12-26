<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Requests\User;

use Modules\Product\App\Http\Requests\User\ValidatesProductBrowseFilters;

class StorefrontFacetsRequest extends StorefrontCurrencyRequest
{
    use ValidatesProductBrowseFilters;

    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...$this->browseFilters(),
            'minRating' => ['nullable', 'integer', 'between:1,5'],
        ];
    }

    public function filters(): array
    {
        return $this->safe()->except(['currency_id', 'per_page']);
    }
}
