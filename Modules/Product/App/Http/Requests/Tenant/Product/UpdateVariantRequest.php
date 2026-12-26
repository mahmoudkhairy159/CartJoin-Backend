<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\Tenant\Product;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateVariantRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $rules = [];

        // Per-locale translatable fields (mirrors the Product store request).
        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $rules[$locale.'.name'] = ['nullable', 'string', 'max:255'];
            $rules[$locale.'.description'] = ['nullable', 'string'];
        }

        $rules['sku'] = ['nullable', 'string', 'max:255'];
        $rules['price'] = ['sometimes', 'numeric', 'min:0'];
        $rules['compare_at_price'] = ['nullable', 'numeric', 'min:0'];
        $rules['cost_price'] = ['nullable', 'numeric', 'min:0'];
        $rules['weight'] = ['nullable', 'numeric', 'min:0'];
        $rules['image_id'] = ['nullable', 'integer', Rule::exists('product_images', 'id')->where('product_id', (int) $this->route('productId'))];
        $rules['is_active'] = ['nullable', 'in:0,1,true,false'];
        $rules['sort_order'] = ['nullable', 'integer', 'min:1'];
        $rules['attributeValues'] = ['sometimes', 'array'];
        $rules['attributeValues.*'] = ['integer', VariantRules::attributeValue()];

        return $rules;
    }
}
