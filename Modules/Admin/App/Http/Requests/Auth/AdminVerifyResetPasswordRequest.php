<?php

declare(strict_types=1);

namespace Modules\Admin\App\Http\Requests\Auth;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class AdminVerifyResetPasswordRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [

            'code' => ['required', 'alpha_num'],
            'email' => ['required', 'email',  'exists:admins,email']
        ];
    }
}
