<?php

declare(strict_types=1);

namespace Modules\Area\App\Http\Requests\Admin\City;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateCityRequest extends BaseFormRequest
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
        $rules['longitude'] = ['required', 'string'];
        $rules['latitude'] = ['required', 'string'];
        $rules['country_id'] = ['required', 'exists:countries,id'];
        $rules['state_id'] = ['required', 'exists:states,id'];
        $rules['is_active'] = ['required', 'in:0,1'];

        return $rules;
    }
}
