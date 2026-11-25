<?php

declare(strict_types=1);

namespace Modules\Area\App\Http\Requests\Admin\Country;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreCountryRequest extends BaseFormRequest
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
        $rules['code'] = ['required', 'unique:countries,code'];
        $rules['phone_code'] = ['required'];
        $rules['timezone'] = ['required', 'string', 'timezone', 'max:64'];
        $rules['currency_id'] = ['required', Rule::exists('currencies', 'id')->where('is_active', 1)];
        $rules['longitude'] = ['required', 'string'];
        $rules['latitude'] = ['required', 'string'];
        $rules['is_active'] = ['required', 'in:0,1'];

        return $rules;
    }
}
