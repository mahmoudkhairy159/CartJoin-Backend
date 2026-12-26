<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Requests\User;

use App\Support\ApiPagination;
use Illuminate\Validation\Rule;

final class StorefrontProductsRequest extends StorefrontFacetsRequest
{
    public function rules(): array
    {
        // CatalogCurrency::bounds accepts a plain amount with up to two fractional digits.
        $price = ['nullable', 'regex:/^\d{1,12}(\.\d{1,2})?$/D'];

        return [
            ...parent::rules(),
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
            'attributeValueId' => $this->shopIds(),
            'minPrice' => $price,
            'maxPrice' => $price,
            'sort' => ['nullable', 'string', Rule::in(['relevance', 'price_asc', 'price_desc', 'newest', 'popular'])],
        ];
    }

    public function perPage(): int
    {
        return min(48, ApiPagination::limit($this->validated('per_page'), 12));
    }
}
