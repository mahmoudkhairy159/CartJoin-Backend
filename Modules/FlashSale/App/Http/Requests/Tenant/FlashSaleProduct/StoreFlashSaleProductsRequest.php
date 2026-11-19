<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Requests\Tenant\FlashSaleProduct;

class StoreFlashSaleProductsRequest extends FlashSaleProductInput
{
    public function rules(): array
    {
        $rules = [
            'products' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'preview' => ['sometimes', 'boolean'],
        ];
        foreach ($this->productRules(true) as $field => $fieldRules) {
            $rules['products.*.'.$field] = $fieldRules;
        }
        $rules['products.*.variant_id'][] = 'distinct';

        return $rules;
    }
}
