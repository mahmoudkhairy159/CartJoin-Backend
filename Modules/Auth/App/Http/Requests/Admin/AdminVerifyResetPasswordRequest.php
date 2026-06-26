<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\Admin;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class AdminVerifyResetPasswordRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'code'  => ['required', 'alpha_num'],
            'email' => ['required', 'email', 'exists:admins,email']
        ];
    }
}
