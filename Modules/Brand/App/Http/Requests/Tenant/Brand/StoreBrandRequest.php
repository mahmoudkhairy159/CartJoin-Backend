<?php

declare(strict_types=1);

namespace Modules\Brand\App\Http\Requests\Tenant\Brand;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Helpers\MySlugHelper;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Brand\App\Models\Brand;

class StoreBrandRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * Note: tenant_id is never accepted from the body on the tenant surface;
     * it is stamped from the authenticated tenant in the service.
     */
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.name'] = ['required', 'string', 'max:255'];
            $rules[$locale.'.description'] = ['nullable', 'string'];
        }

        $rules['website_url'] = ['nullable', 'url', 'max:255'];
        $rules['image'] = ['nullable', 'image'];
        $rules['sort_order'] = ['nullable', 'integer', 'min:1'];
        $rules['is_active'] = ['required', 'in:0,1'];

        return $rules;
    }

    /**
     * Add a per-(tenant, locale, slug) uniqueness check.
     *
     * Tenant ID is resolved from the authenticated tenant-api guard user,
     * never from the request body.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $tenantId = app(TenantContextInterface::class)->id();

            if ($tenantId === null) {
                return;
            }

            $locales = core()->getSupportedLanguagesKeys();

            foreach ($locales as $locale) {
                $name = $this->input("$locale.name");

                if ($name === null || $name === '') {
                    continue;
                }

                $candidateSlug = MySlugHelper::slug($name, '-');

                $exists = Brand::where('tenant_id', $tenantId)
                    ->whereHas('translations', function ($q) use ($locale, $candidateSlug): void {
                        $q->where('locale', $locale)->where('slug', $candidateSlug);
                    })
                    ->exists();

                if ($exists) {
                    $validator->errors()->add(
                        "$locale.name",
                        __('brand::app.brands.slug-already-taken', [
                            'slug' => $candidateSlug,
                            'locale' => $locale,
                        ])
                    );
                }
            }
        });
    }
}
