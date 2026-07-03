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
        $tenantId = $this->integer('tenant_id');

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
            // parent must exist and not be the category itself (would create a cycle)
            Rule::exists('categories', 'id')->whereNot('id', $categoryId),
        ];
        $rules['image'] = ['nullable', 'image'];
        $rules['icon'] = ['nullable', 'image'];
        $rules['sort_order'] = ['nullable', 'integer', 'min:0'];
        $rules['is_active'] = ['required', 'in:0,1'];

        return $rules;
    }

    /**
     * Per-(tenant, locale, slug) uniqueness checks, excluding the current category.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $categoryId = (int) $this->route('category');
            $tenantId = $this->integer('tenant_id');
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
