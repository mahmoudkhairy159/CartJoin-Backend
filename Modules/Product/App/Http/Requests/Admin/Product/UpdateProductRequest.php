<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\Admin\Product;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Product\App\Services\ProductMedia\ProductMediaInputHandler;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Enums\ProductType;
use Modules\Product\App\Enums\WeightUnit;
use Modules\Product\App\Models\Product;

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
        $productId = (int) ($this->route('product') ?? $this->route('id'));
        $tenantId = Product::query()->find($productId)?->tenant_id;
        $existingCategoryIds = DB::table('product_category')->where('product_id', $productId)->pluck('category_id')->all();
        $rules['categories.*'] = ['integer', 'distinct', Rule::exists('categories', 'id')
            ->where('tenant_id', $tenantId)
            ->where(fn ($query) => $query->where('is_active', 1)->orWhereIn('id', $existingCategoryIds))];

                // Gallery uploads ride on the write: each entry becomes a
        // product_images row (see ProductMediaInputHandler). The single
        // `image` cover keeps its own field.
        $rules['images'] = ['nullable', 'array', 'max:' . ProductMediaInputHandler::MAX_IMAGES];
        $rules['images.*'] = ['image', 'mimes:jpeg,png,jpg,webp', 'max:5000'];

                // Declaring the cover here closes the admin surface's validation gap
        // (products.md Constraint 3): the repository uploads `image` off the
        // raw request, so an undeclared field sailed through with no checks.
        $rules['image'] = ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:5000'];
        return $rules;
    }
}
