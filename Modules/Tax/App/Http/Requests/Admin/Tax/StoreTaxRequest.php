<?php

declare(strict_types=1);

namespace Modules\Tax\App\Http\Requests\Admin\Tax;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreTaxRequest extends BaseFormRequest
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

        $rules['tenant_id'] = ['required', Rule::exists('tenants', 'id')->where('is_active', 1)];
        $rules['code'] = ['required', 'string', 'max:50', 'unique:taxes,code'];
        $rules['rate'] = ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,4'];
        $rules['country_id'] = ['required', Rule::exists('countries', 'id')->where('is_active', 1)];
        $rules['is_active'] = ['required', 'in:0,1'];

        return $rules;
    }
}
