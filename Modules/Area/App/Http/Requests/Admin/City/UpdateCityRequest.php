<?php

declare(strict_types=1);

namespace Modules\Area\App\Http\Requests\Admin\City;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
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
        $city = DB::table('cities')->where('id', $this->route('city'))->first(['country_id', 'state_id']);
        $rules['country_id'] = ['required', Rule::exists('countries', 'id')
            ->where(fn ($query) => $query->where('is_active', 1)->orWhere('id', $city?->country_id))];
        $rules['state_id'] = ['required', Rule::exists('states', 'id')
            ->where('country_id', (int) $this->input('country_id'))
            ->where(fn ($query) => $query->where('is_active', 1)->orWhere('id', $city?->state_id))];
        $rules['is_active'] = ['required', 'in:0,1'];

        return $rules;
    }
}
