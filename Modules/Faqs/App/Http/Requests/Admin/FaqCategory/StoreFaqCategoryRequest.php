<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Http\Requests\Admin\FaqCategory;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreFaqCategoryRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.name'] = ['required', 'string', 'max:255'];
        }

        $rules['tenant_id'] = ['required', 'exists:tenants,id'];
        $rules['sort_order'] = ['nullable', 'integer', 'min:0'];
        $rules['is_active'] = ['required', 'in:0,1'];

        return $rules;
    }
}
