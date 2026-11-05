<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\Tenant\Product;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Product\App\Services\ProductMedia\ProductMediaInputHandler;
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
        $rules['image'] = ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:5000'];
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

                // Gallery uploads ride on the write: each entry becomes a
        // product_images row (see ProductMediaInputHandler). The single
        // `image` cover keeps its own field.
        $rules['images'] = ['nullable', 'array', 'max:' . ProductMediaInputHandler::MAX_IMAGES];
        $rules['images.*'] = ['image', 'mimes:jpeg,png,jpg,webp', 'max:5000'];

        return $rules;
    }

    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }
}
