<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Http\Requests\Admin\FaqCategory;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreFaqCategoryRequest extends BaseFormRequest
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
            $rules[$locale.'.name'] = [$presence, 'string', 'max:255'];
        }

        $rules['tenant_id'] = ['required', Rule::exists('tenants', 'id')->where('is_active', 1)];
        $rules['sort_order'] = ['nullable', 'integer', 'min:1', 'max:2147483647'];
        $rules['is_active'] = ['required', 'in:0,1'];

        return $rules;
    }
}
