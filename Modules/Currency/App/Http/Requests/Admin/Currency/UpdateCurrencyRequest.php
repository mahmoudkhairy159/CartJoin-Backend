<?php

declare(strict_types=1);

namespace Modules\Currency\App\Http\Requests\Admin\Currency;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateCurrencyRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $id = $this->route('id');
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.name'] = ['required', 'string', 'max:255'];
        }

        // ISO 4217 codes are 3 uppercase letters; must remain unique across rows.
        $rules['code'] = ['required', 'string', 'regex:/^[A-Z]{3}$/', 'max:10', Rule::unique('currencies', 'code')->ignore($id)];
        $rules['symbol'] = ['nullable', 'string', 'max:10'];
        $rules['exchange_rate'] = ['nullable', 'numeric', 'min:0', 'decimal:0,6'];
        $rules['is_active'] = ['nullable', 'in:0,1'];

        return $rules;
    }
}
