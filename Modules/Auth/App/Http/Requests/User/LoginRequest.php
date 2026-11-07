<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\User;

use App\Support\CoreConfigValue;
use App\Support\PhoneNormalizer;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class LoginRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'identity' => [
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    $phoneLoginEnabled = CoreConfigValue::bool('auth_user_phone_login_enabled', (bool) config('user_auth.user.phone_login_enabled', true));
                    $dualLoginEnabled = CoreConfigValue::bool('auth_user_dual_login_enabled', (bool) config('user_auth.user.dual_login_enabled', true));
                    $normalizedPhone = PhoneNormalizer::normalizePhone($value);

                    if (($phoneLoginEnabled && ! $dualLoginEnabled && $normalizedPhone === null) || (! $phoneLoginEnabled && $normalizedPhone !== null)) {
                        $fail(__('user::app.auth.validation.invalid_credentials'));
                    }
                },
            ],
            'password' => ['required'],
        ];
    }
}
