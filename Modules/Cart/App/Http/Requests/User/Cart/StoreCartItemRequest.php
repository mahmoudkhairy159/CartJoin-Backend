<?php

declare(strict_types=1);

namespace Modules\Cart\App\Http\Requests\User\Cart;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Product\App\Models\ProductVariant;

class StoreCartItemRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'variant_id' => ['required', 'integer', Rule::exists(ProductVariant::class, 'id')],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000'],
        ];
    }
}
