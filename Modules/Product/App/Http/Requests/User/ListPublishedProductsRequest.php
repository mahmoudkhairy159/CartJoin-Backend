<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\User;

use App\Support\ApiPagination;

final class ListPublishedProductsRequest extends PublishedProductRequest
{
    use ValidatesProductBrowseFilters;

    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...$this->browseFilters(),
            ...$this->productOrdering(),
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function filters(): array
    {
        return $this->safe()->except(['page', 'per_page', 'currency_id']);
    }

    public function perPage(): int
    {
        return ApiPagination::limit($this->validated('per_page'), 12);
    }
}
