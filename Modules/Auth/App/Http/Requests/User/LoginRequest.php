<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\User;

use App\Support\PhoneNormalizer;
use Modules\Auth\App\Services\User\CustomerAuthPolicy;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class LoginRequest extends BaseFormRequest
{
    public function rules(CustomerAuthPolicy $policy): array
    {
        return [
            'identity' => [
                'required',
                'string',
                function ($attribute, $value, $fail) use ($policy) {
                    if (is_string($value) && ! $policy->allowsIdentity(PhoneNormalizer::normalizePhone($value) !== null)) {
                        $fail(__('user::app.auth.validation.invalid_credentials'));
                    }
                },
            ],
            'password' => ['required', 'string'],
        ];
    }
}
