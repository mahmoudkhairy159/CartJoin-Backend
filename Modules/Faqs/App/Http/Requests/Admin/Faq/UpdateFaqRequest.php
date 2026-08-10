<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Http\Requests\Admin\Faq;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Faqs\App\Models\Faq;

class UpdateFaqRequest extends BaseFormRequest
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

        $tenantId = (int) Faq::query()->find((int) $this->route('id'))?->tenant_id;
        $rules['faq_category_id'] = [
            'nullable',
            Rule::exists('faq_categories', 'id')->where('tenant_id', $tenantId),
        ];
        $rules['sort_order'] = ['nullable', 'integer', 'min:1'];
        $rules['is_active'] = ['required', 'in:0,1'];

        return $rules;
    }
}
