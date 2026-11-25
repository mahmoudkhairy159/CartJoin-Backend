<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Http\Requests\Admin\Faq;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreFaqRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $presence = in_array($this->input('is_active'), [0, '0'], true) ? 'nullable' : 'required';
        $rules = [];

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.question'] = [$presence, 'string', 'max:500'];
            $rules[$locale.'.answer'] = [$presence, 'string', 'max:50000'];
        }

        $rules['tenant_id'] = ['required', Rule::exists('tenants', 'id')->where('is_active', 1)];
        $rules['faq_category_id'] = [
            'nullable',
            Rule::exists('faq_categories', 'id')->where('tenant_id', (int) $this->input('tenant_id'))->where('is_active', 1),
        ];
        $rules['sort_order'] = ['nullable', 'integer', 'min:1', 'max:2147483647'];
        $rules['is_active'] = ['required', 'in:0,1'];

        return $rules;
    }
}
