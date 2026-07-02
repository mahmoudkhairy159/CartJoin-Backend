<?php

declare(strict_types=1);

namespace Modules\Tax\App\Http\Requests\Tenant\Tax;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreTaxRequest extends BaseFormRequest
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
            $rules[$locale.'.name'] = ['required', 'string', 'max:255'];
        }

        $rules['code'] = ['required', 'string', 'max:50', 'unique:taxes,code'];
        $rules['rate'] = ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,4'];
        $rules['country_id'] = ['nullable', 'exists:countries,id'];
        $rules['is_active'] = ['required', 'in:0,1'];

        return $rules;
    }
}
