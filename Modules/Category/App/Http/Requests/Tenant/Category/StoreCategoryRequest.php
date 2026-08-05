<?php

declare(strict_types=1);

namespace Modules\Category\App\Http\Requests\Tenant\Category;

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Category\App\Models\Category;

class StoreCategoryRequest extends BaseFormRequest
{
    /**
     * Note: tenant_id is never accepted from the body on the tenant surface;
     * it is stamped from the authenticated tenant in the service.
     */
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        $tenantId = $this->resolvedTenantId();

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.name'] = ['required', 'string', 'max:255'];
            $rules[$locale.'.slug'] = ['required', 'string', 'max:255'];
            $rules[$locale.'.meta_title'] = ['nullable', 'string', 'max:255'];
            $rules[$locale.'.meta_description'] = ['nullable', 'string'];
            $rules[$locale.'.description'] = ['nullable', 'string'];
        }

        $rules['parent_id'] = [
            'nullable',
            'integer',
            Rule::exists('categories', 'id')->where(function ($query) use ($tenantId) {
                $query->where('tenant_id', $tenantId);
            }),
        ];
        $rules['image'] = ['nullable', 'image'];
        $rules['icon'] = ['nullable', 'image'];
        $rules['sort_order'] = ['nullable', 'integer', 'min:1'];
        $rules['is_active'] = ['required', 'in:0,1'];

        return $rules;
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $tenantId = $this->resolvedTenantId();
            $locales = core()->getSupportedLanguagesKeys();

            foreach ($locales as $locale) {
                $slug = $this->input("$locale.slug");

                if ($slug === null) {
                    continue;
                }

                $exists = Category::where('tenant_id', $tenantId)
                    ->whereHas('translations', function ($q) use ($locale, $slug) {
                        $q->where('locale', $locale)->where('slug', $slug);
                    })
                    ->exists();

                if ($exists) {
                    $validator->errors()->add("$locale.slug", __('category::app.categories.slug-already-taken'));
                }
            }
        });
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
