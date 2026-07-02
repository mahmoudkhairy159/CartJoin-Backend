<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Http\Requests\Tenant\Faq;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreFaqRequest extends BaseFormRequest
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
            $rules[$locale.'.question'] = ['required', 'string', 'max:500'];
            $rules[$locale.'.answer'] = ['required', 'string'];
        }

        $rules['faq_category_id'] = ['nullable', 'exists:faq_categories,id'];
        $rules['sort_order'] = ['nullable', 'integer', 'min:0'];
        $rules['is_active'] = ['required', 'in:0,1'];

        return $rules;
    }
}
