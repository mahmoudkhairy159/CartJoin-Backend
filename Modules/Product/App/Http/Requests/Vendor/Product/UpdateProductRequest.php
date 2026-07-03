<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\Vendor\Product;

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Product\App\Enums\ProductType;
use Modules\Product\App\Enums\WeightUnit;

class UpdateProductRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];
        $tenantId = $this->resolvedTenantId();

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.name'] = ['sometimes', 'string', 'max:255'];
            $rules[$locale.'.slug'] = ['nullable', 'string', 'max:255'];
            $rules[$locale.'.description'] = ['nullable', 'string'];
        }

        $rules['type'] = ['sometimes', 'integer', 'in:'.implode(',', ProductType::values())];
        // Vendors cannot publish/unpublish directly; that's submit-for-review.
        $rules['status'] = ['prohibited'];
        $rules['sku'] = ['nullable', 'string', 'max:255'];
        $rules['slug'] = ['nullable', 'string', 'max:255'];
        $rules['image'] = ['nullable', 'image'];
        $rules['brand_id'] = ['nullable', 'integer', Rule::exists('brands', 'id')->where('tenant_id', $tenantId)];
        $rules['categories'] = ['sometimes', 'array'];
        $rules['categories.*'] = ['integer', Rule::exists('categories', 'id')->where('tenant_id', $tenantId)];
        $rules['weight'] = ['nullable', 'numeric', 'min:0'];
        $rules['weight_unit'] = ['nullable', 'integer', 'in:'.implode(',', WeightUnit::values())];

        return $rules;
    }

    protected function resolvedTenantId(): ?int
    {
        if (Auth::guard('vendor-api')->check()) {
            return (int) Auth::guard('vendor-api')->user()->tenant_id;
        }

        foreach (['tenant-api', 'user-api'] as $guard) {
            if (Auth::guard($guard)->check()) {
                return (int) Auth::guard($guard)->user()->tenant_id;
            }
        }

        return null;
    }
}
