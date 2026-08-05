<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Http\Requests\Admin\Faq;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreFaqRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.question'] = ['required', 'string', 'max:500'];
            $rules[$locale.'.answer'] = ['required', 'string'];
        }

        $rules['tenant_id'] = ['required', 'exists:tenants,id'];
        $rules['faq_category_id'] = ['nullable', 'exists:faq_categories,id'];
        $rules['sort_order'] = ['nullable', 'integer', 'min:1'];
        $rules['is_active'] = ['required', 'in:0,1'];

        return $rules;
    }
}
