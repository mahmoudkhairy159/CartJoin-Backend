<?php

declare(strict_types=1);

namespace Modules\Admin\App\Http\Requests\Auth;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class AdminResetPasswordRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [

            'email' => ['required', 'email', 'exists:admins,email'],
            'password' => [
                'required',
                'confirmed',
                'string',
                'min:8',
                'max:256',
                'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).+$/'
            ],
            'code' => ['required', 'alpha_num']
        ];
    }
}
