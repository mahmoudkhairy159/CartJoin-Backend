<?php

declare(strict_types=1);

namespace Modules\Area\App\Http\Requests\Admin\City;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreCityRequest extends BaseFormRequest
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
        $rules['country_id'] = ['required', Rule::exists('countries', 'id')->where('is_active', 1)];
        $rules['state_id'] = ['required', Rule::exists('states', 'id')
            ->where('country_id', (int) $this->input('country_id'))->where('is_active', 1)];
        $rules['is_active'] = ['required', 'in:0,1'];

        return $rules;
    }
}
