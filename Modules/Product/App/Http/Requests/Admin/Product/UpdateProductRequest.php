<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\Admin\Product;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Enums\ProductType;
use Modules\Product\App\Enums\WeightUnit;

class UpdateProductRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $rules = [];

        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $rules[$locale.'.name'] = ['sometimes', 'string', 'max:255'];
            $rules[$locale.'.slug'] = ['nullable', 'string', 'max:255'];
            $rules[$locale.'.description'] = ['nullable', 'string'];
        }

        $rules['type'] = ['sometimes', 'integer', 'in:'.implode(',', ProductType::values())];
        $rules['status'] = ['sometimes', 'integer', 'in:'.implode(',', ProductStatus::values())];
        $rules['sku'] = ['nullable', 'string', 'max:255'];
        $rules['slug'] = ['nullable', 'string', 'max:255'];
        $rules['weight_unit'] = ['nullable', 'integer', 'in:'.implode(',', WeightUnit::values())];
        // Category assignment (PROD-OPEN-3): omitted leaves the pivot alone,
        // an empty array clears it.
        $rules['categories'] = ['nullable', 'array', 'max:50'];
        $rules['categories.*'] = ['integer', 'distinct', Rule::exists('categories', 'id')];

        return $rules;
    }
}
