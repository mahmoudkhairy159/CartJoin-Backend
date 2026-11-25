<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\Admin\Product;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Product\App\Services\ProductMedia\ProductMediaInputHandler;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Enums\ProductType;
use Modules\Product\App\Enums\WeightUnit;

class StoreProductRequest extends BaseFormRequest
{
    /**
     * Admin surface: cross-tenant moderation. tenant_id is supplied by the
     * request body so the admin can act on any tenant.
     */
    public function rules(): array
    {
        $rules = [];

        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $rules[$locale.'.name'] = ['nullable', 'string', 'max:255'];
            $rules[$locale.'.slug'] = ['nullable', 'string', 'max:255'];
            $rules[$locale.'.description'] = ['nullable', 'string'];
        }

        $rules['tenant_id'] = ['required', 'integer', Rule::exists('tenants', 'id')->where('is_active', 1)];
        $rules['type'] = ['nullable', 'integer', 'in:'.implode(',', ProductType::values())];
        $rules['status'] = ['nullable', 'integer', 'in:'.implode(',', ProductStatus::values())];
        $rules['sku'] = ['nullable', 'string', 'max:255'];
        $rules['slug'] = ['nullable', 'string', 'max:255'];
        $rules['weight_unit'] = ['nullable', 'integer', 'in:'.implode(',', WeightUnit::values())];
        // Category assignment (PROD-OPEN-3). The service syncs the pivot and
        // marks the first id as primary.
        $rules['categories'] = ['nullable', 'array', 'max:50'];
        $rules['categories.*'] = ['integer', 'distinct', Rule::exists('categories', 'id')
            ->where('tenant_id', (int) $this->input('tenant_id'))->where('is_active', 1)];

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
