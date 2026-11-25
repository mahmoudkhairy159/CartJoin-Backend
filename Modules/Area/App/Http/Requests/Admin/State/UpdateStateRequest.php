<?php

declare(strict_types=1);

namespace Modules\Area\App\Http\Requests\Admin\State;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateStateRequest extends BaseFormRequest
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
        $currentCountryId = DB::table('states')->where('id', $this->route('state'))->value('country_id');
        $rules['country_id'] = ['required', Rule::exists('countries', 'id')
            ->where(fn ($query) => $query->where('is_active', 1)->orWhere('id', $currentCountryId))];
        $rules['code'] = ['nullable'];
        $rules['is_active'] = ['required', 'in:0,1'];

        return $rules;
    }
}
