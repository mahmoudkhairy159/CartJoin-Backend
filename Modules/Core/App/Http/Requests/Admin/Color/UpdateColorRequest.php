<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Requests\Admin\Color;

use Illuminate\Contracts\Validation\ValidationRule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateColorRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [
            'code' => ['required', 'string', 'max:255'],
        ];

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.title'] = [
                'required',
                'string',
                'max:5000',
            ];
        }

        return $rules;
    }
}
