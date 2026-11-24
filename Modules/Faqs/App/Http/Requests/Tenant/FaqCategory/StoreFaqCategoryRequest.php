<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Http\Requests\Tenant\FaqCategory;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreFaqCategoryRequest extends BaseFormRequest
{
    /**
     * Note: tenant_id is never accepted from the body on the tenant surface;
     * it is stamped from the authenticated tenant in the service.
     */
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $presence = in_array($this->input('is_active'), [0, '0'], true) ? 'nullable' : 'required';
        $rules = [];

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.name'] = [$presence, 'string', 'max:255'];
        }

        $rules['sort_order'] = ['nullable', 'integer', 'min:1', 'max:2147483647'];
        $rules['is_active'] = ['required', 'in:0,1'];

        return $rules;
    }
}
