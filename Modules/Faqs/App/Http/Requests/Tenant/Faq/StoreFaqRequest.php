<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Http\Requests\Tenant\Faq;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Validation\Rule;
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
        $presence = in_array($this->input('is_active'), [0, '0'], true) ? 'nullable' : 'required';
        $rules = [];

        $tenantId = $this->resolvedTenantId();

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.question'] = [$presence, 'string', 'max:500'];
            $rules[$locale.'.answer'] = [$presence, 'string', 'max:50000'];
        }

        $rules['faq_category_id'] = [
            'nullable',
            'integer',
            Rule::exists('faq_categories', 'id')->where(function ($query) use ($tenantId) {
                $query->where('tenant_id', $tenantId);
            }),
        ];
        $rules['sort_order'] = ['nullable', 'integer', 'min:1', 'max:2147483647'];
        $rules['is_active'] = ['required', 'in:0,1'];

        return $rules;
    }

    /**
     * Resolve the tenant_id from the authenticated tenant-api guard only.
     *
     * Returns null when the guard is not set, which causes the faq_category_id
     * exists rule to fail closed (reject the value) rather than silently pass.
     */
    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }
}
