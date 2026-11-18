<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\Vendor\Product;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Product\App\Enums\ProductType;
use Modules\Product\App\Enums\WeightUnit;
use Modules\Product\App\Services\ProductMedia\ProductMediaInputHandler;

class StoreProductRequest extends BaseFormRequest
{
    /**
     * Vendor surface: tenant_id and vendor_id are stamped from the
     * authenticated vendor admin (dual-scoped), never from the body.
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
        // Vendors create drafts only; status cannot be force-set.
        $rules['status'] = ['prohibited'];
        $rules['published_at'] = ['prohibited'];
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
        $rules['sort_order'] = ['nullable', 'integer', 'min:1'];
        $rules['is_featured'] = ['nullable', 'in:0,1,true,false'];

        // Gallery uploads ride on the write: each entry becomes a
        // product_images row (see ProductMediaInputHandler). The single
        // `image` cover keeps its own field.
        $rules['images'] = ['nullable', 'array', 'max:'.ProductMediaInputHandler::MAX_IMAGES];
        $rules['images.*'] = ['image', 'mimes:jpeg,png,jpg,webp', 'max:5000'];

        return $rules;
    }

    /**
     * Resolve the tenant id for validation rules (brand/category existence).
     *
     * For vendor-api the tenant_id comes from the ResolveVendorTenantMiddleware
     * (merged into the request), not from the VendorAdmin model which has no
     * tenant_id attribute.
     */
    protected function resolvedTenantId(): ?int
    {
        if (Auth::guard('vendor-api')->check()) {
            return app(TenantContextInterface::class)->id();
        }

        foreach (['tenant-api', 'user-api'] as $guard) {
            if (Auth::guard($guard)->check()) {
                return (int) app(TenantContextInterface::class)->id();
            }
        }

        return null;
    }
}
