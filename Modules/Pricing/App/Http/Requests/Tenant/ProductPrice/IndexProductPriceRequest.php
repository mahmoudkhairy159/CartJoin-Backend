<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Http\Requests\Tenant\ProductPrice;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class IndexProductPriceRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'variantId' => ['sometimes', 'integer'],
            'type' => ['sometimes', 'integer'],
            'minQty' => ['sometimes', 'integer', 'min:1'],
            'active' => ['sometimes', 'boolean'],
            'priceRange' => ['sometimes', 'array'],
            'dateRange' => ['sometimes', 'array'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
