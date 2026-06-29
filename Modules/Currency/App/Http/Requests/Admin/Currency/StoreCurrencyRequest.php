<?php

declare(strict_types=1);

namespace Modules\Currency\App\Http\Requests\Admin\Currency;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreCurrencyRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * The currency `name` is translatable; the ISO 4217 code, symbol and
     * exchange_rate live on the base `currencies` table.
     */
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.name'] = ['required', 'string', 'max:255'];
        }

        // ISO 4217 codes are 3 uppercase letters (e.g., USD, EUR, SAR).
        $rules['code'] = ['required', 'string', 'regex:/^[A-Z]{3}$/', 'max:10', 'unique:currencies,code'];
        $rules['symbol'] = ['nullable', 'string', 'max:10'];
        $rules['exchange_rate'] = ['nullable', 'numeric', 'min:0', 'decimal:0,6'];
        $rules['is_active'] = ['nullable', 'in:0,1'];

        return $rules;
    }
}
