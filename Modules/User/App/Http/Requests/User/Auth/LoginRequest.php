<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\User\Auth;

use App\Support\PhoneNormalizer;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class LoginRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'identity' => [
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    $phoneLoginEnabled = (bool) config('user_auth.user.phone_login_enabled', true);
                    $dualLoginEnabled = (bool) config('user_auth.user.dual_login_enabled', true);
                    $normalizedPhone = PhoneNormalizer::normalizePhone($value);

                    if ($phoneLoginEnabled && ! $dualLoginEnabled && $normalizedPhone === null) {
                        $fail(__('user::app.auth.validation.invalid_credentials'));
                    }
                },
            ],
            'password' => ['required'],
        ];
    }
}
