<?php

declare(strict_types=1);

namespace Modules\Category\App\Http\Requests\Admin\Category;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Category\App\Models\Category;

class UpdateCategoryRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        $categoryId = (int) $this->route('category');
        $tenantId = $this->resolvedOwningTenantId($categoryId);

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
            // parent must exist in the same tenant and not be the category itself (cycle guard)
            Rule::exists('categories', 'id')
                ->where('tenant_id', $tenantId)
                ->whereNot('id', $categoryId),
        ];
        $rules['image'] = ['nullable', 'image'];
        $rules['icon'] = ['nullable', 'image'];
        $rules['sort_order'] = ['nullable', 'integer', 'min:0'];
        $rules['is_active'] = ['required', 'in:0,1'];

        return $rules;
    }

    /**
     * Resolve the owning tenant from the category being updated.
     * tenant_id is NOT part of the update payload for Admin — it is immutable.
     * Falls back to 0 to fail the parent_id exists constraint safely if the
     * category does not exist.
     */
    protected function resolvedOwningTenantId(int $categoryId): int
    {
        $category = Category::find($categoryId);

        return $category ? (int) $category->tenant_id : 0;
    }

    /**
     * Per-(tenant, locale, slug) uniqueness checks, excluding the current category.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $categoryId = (int) $this->route('category');
            $tenantId = $this->resolvedOwningTenantId($categoryId);
            $locales = core()->getSupportedLanguagesKeys();

            foreach ($locales as $locale) {
                $slug = $this->input("$locale.slug");

                if ($slug === null) {
                    continue;
                }

                $exists = Category::where('tenant_id', $tenantId)
                    ->where('id', '!=', $categoryId)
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
}
