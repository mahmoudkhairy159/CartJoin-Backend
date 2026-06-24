<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\User\Auth;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class ChangePasswordRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'old_password' => ['required', 'string'],
            'password' => [
                'required',
                'min:8',
                'confirmed',
                function ($attribute, $value, $fail) {
                    if (
                        ! preg_match('/[A-Z]/', $value) ||
                        ! preg_match('/[a-z]/', $value) ||
                        ! preg_match('/[0-9]/', $value) ||
                        ! preg_match('/[\W_]/', $value)
                    ) {
                        $fail(__('driver::validation.password.complexity'));
                    }
                },
            ],
        ];
    }
}
