<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\Tenant\Product;

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Enums\ProductType;
use Modules\Product\App\Enums\WeightUnit;

class StoreProductRequest extends BaseFormRequest
{
    /**
     * tenant_id is never accepted from the body on the tenant surface;
     * it is stamped from the authenticated tenant in the service.
     */
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];
        $tenantId = $this->resolvedTenantId();

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.name'] = ['required', 'string', 'max:255'];
            $rules[$locale.'.slug'] = ['nullable', 'string', 'max:255'];
            $rules[$locale.'.description'] = ['nullable', 'string'];
            $rules[$locale.'.short_description'] = ['nullable', 'string'];
            $rules[$locale.'.meta_title'] = ['nullable', 'string', 'max:255'];
            $rules[$locale.'.meta_description'] = ['nullable', 'string'];
        }

        $rules['type'] = ['required', 'integer', 'in:'.implode(',', ProductType::values())];
        $rules['status'] = ['nullable', 'integer', 'in:'.implode(',', ProductStatus::values())];
        $rules['sku'] = ['nullable', 'string', 'max:255'];
        $rules['slug'] = ['nullable', 'string', 'max:255'];
        $rules['image'] = ['nullable', 'image'];
        $rules['brand_id'] = ['nullable', 'integer', Rule::exists('brands', 'id')->where('tenant_id', $tenantId)];
        $rules['categories'] = ['nullable', 'array'];
        $rules['categories.*'] = ['integer', Rule::exists('categories', 'id')->where('tenant_id', $tenantId)];
        $rules['weight'] = ['nullable', 'numeric', 'min:0'];
        $rules['weight_unit'] = ['nullable', 'integer', 'in:'.implode(',', WeightUnit::values())];
        $rules['width'] = ['nullable', 'numeric', 'min:0'];
        $rules['height'] = ['nullable', 'numeric', 'min:0'];
        $rules['depth'] = ['nullable', 'numeric', 'min:0'];
        $rules['dimension_unit'] = ['nullable', 'string', 'max:10'];
        $rules['tax_class_id'] = ['nullable', 'integer'];
        $rules['sort_order'] = ['nullable', 'integer', 'min:1'];
        $rules['is_featured'] = ['nullable', 'in:0,1,true,false'];
        $rules['published_at'] = ['nullable', 'date'];

        return $rules;
    }

    protected function resolvedTenantId(): ?int
    {
        foreach (['tenant-api', 'user-api', 'vendor-api'] as $guard) {
            if (Auth::guard($guard)->check()) {
                return (int) Auth::guard($guard)->user()->tenant_id;
            }
        }

        return null;
    }
}
