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
        $presence = in_array($this->input('is_active'), [0, '0'], true) ? 'nullable' : 'required';
        $rules = [];

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.question'] = [$presence, 'string', 'max:500'];
            $rules[$locale.'.answer'] = [$presence, 'string', 'max:50000'];
        }

        // The admin surface may move a FAQ between tenants, so `tenant_id` has
        // to be validated — without a rule it never reached validated() and
        // the move silently did nothing. The category is then checked against
        // the tenant the FAQ will belong to, not the one it is leaving.
        $faq = Faq::withoutActiveScope()->find((int) ($this->route('faq') ?? $this->route('id')));
        $rules['tenant_id'] = ['sometimes', 'integer', Rule::exists('tenants', 'id')
            ->where(fn ($query) => $query->where('is_active', 1)->orWhere('id', $faq?->tenant_id))];

        $tenantId = $this->has('tenant_id')
            ? (int) $this->input('tenant_id')
            : (int) $faq?->tenant_id;

        $rules['faq_category_id'] = [
            'nullable',
            Rule::exists('faq_categories', 'id')->where('tenant_id', $tenantId)
                ->where(fn ($query) => $query->where('is_active', 1)->orWhere('id', $faq?->faq_category_id)),
        ];
        $rules['sort_order'] = ['nullable', 'integer', 'min:1', 'max:2147483647'];
        $rules['is_active'] = ['required', 'in:0,1'];

        return $rules;
    }
}
