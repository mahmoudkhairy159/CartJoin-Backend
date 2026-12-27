<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\User;

use Modules\Auth\App\Rules\StrongPasswordRule;

class ResetPasswordRequest extends ForgotPasswordRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            // SEC-008 — same policy as ChangePasswordRequest: recovery must
            // never persist a password authenticated change would reject.
            'password' => ['required', 'string', 'min:8', 'max:128', 'confirmed', new StrongPasswordRule],
            'code' => ['required', 'digits:6'],
        ];
    }
}
