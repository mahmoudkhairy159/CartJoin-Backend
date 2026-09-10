<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\Admin\Product;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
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

        $rules['tenant_id'] = ['required', 'integer', Rule::exists('tenants', 'id')];
        $rules['type'] = ['nullable', 'integer', 'in:'.implode(',', ProductType::values())];
        $rules['status'] = ['nullable', 'integer', 'in:'.implode(',', ProductStatus::values())];
        $rules['sku'] = ['nullable', 'string', 'max:255'];
        $rules['slug'] = ['nullable', 'string', 'max:255'];
        $rules['weight_unit'] = ['nullable', 'integer', 'in:'.implode(',', WeightUnit::values())];
        // Category assignment (PROD-OPEN-3). The service syncs the pivot and
        // marks the first id as primary.
        $rules['categories'] = ['nullable', 'array', 'max:50'];
        $rules['categories.*'] = ['integer', 'distinct', Rule::exists('categories', 'id')];

        return $rules;
    }
}
