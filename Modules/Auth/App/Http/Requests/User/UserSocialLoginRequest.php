<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\User;

use App\Support\PhoneNormalizer;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UserSocialLoginRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'provider'       => ['required', 'in:facebook,google,apple'],
            'provider_token' => ['required', 'string'],
            'phone'          => [
                'nullable',
                'string',
                function ($attribute, $value, $fail) {
                    if ($value && PhoneNormalizer::normalizePhone($value) === null) {
                        $fail('The provided phone number is invalid.');
                    }
                },
            ],
        ];
    }
}
