<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\User;

class VerifyPasswordResetOtpRequest extends ForgotPasswordRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'code' => ['required', 'digits:6']];
    }
}
