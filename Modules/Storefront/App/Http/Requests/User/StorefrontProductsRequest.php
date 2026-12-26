<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Requests\User;

use App\Support\ApiPagination;

final class StorefrontProductsRequest extends StorefrontFacetsRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
            'attributeValueId' => $this->shopIds(),
            ...$this->productOrdering(),
        ];
    }

    public function perPage(): int
    {
        return min(48, ApiPagination::limit($this->validated('per_page'), 12));
    }
}
