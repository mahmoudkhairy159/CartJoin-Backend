<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\User\User;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateUserLanguageRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $rules = [
            'language' => ['required', Rule::in(core()->getSupportedLanguagesKeys())],
        ];

        return $rules;
    }
}
