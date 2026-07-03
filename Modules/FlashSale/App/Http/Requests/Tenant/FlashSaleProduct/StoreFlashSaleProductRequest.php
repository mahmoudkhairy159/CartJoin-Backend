<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Requests\Tenant\FlashSaleProduct;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreFlashSaleProductRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'sale_price' => ['required', 'numeric', 'min:0'],
            'stock_limit' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'in:0,1'],
        ];
    }
}
