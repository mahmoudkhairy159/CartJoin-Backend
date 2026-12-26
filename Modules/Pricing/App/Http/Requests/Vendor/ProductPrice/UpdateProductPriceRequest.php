<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Http\Requests\Vendor\ProductPrice;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Pricing\App\Enums\ProductPriceType;

class UpdateProductPriceRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'variant_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'type' => ['sometimes', 'in:'.implode(',', ProductPriceType::values())],
            'price' => ['sometimes', 'numeric', 'min:0', 'decimal:0,2'],
            'min_quantity' => ['sometimes', 'integer', 'min:1'],
            'start_at' => ['nullable', 'date'],
            'end_at' => ['nullable', 'date', 'after_or_equal:start_at'],
        ];
    }
}
