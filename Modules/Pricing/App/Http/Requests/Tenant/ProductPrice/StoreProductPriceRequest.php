<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Http\Requests\Tenant\ProductPrice;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Pricing\App\Enums\ProductPriceType;

class StoreProductPriceRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'variant_id' => ['required', 'exists:product_variants,id'],
            'type' => ['required', 'in:'.implode(',', ProductPriceType::values())],
            'price' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'min_quantity' => ['required', 'integer', 'min:1'],
            'start_at' => ['nullable', 'date'],
            'end_at' => ['nullable', 'date', 'after_or_equal:start_at'],
        ];
    }
}
