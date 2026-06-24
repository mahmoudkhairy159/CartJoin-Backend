<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Tenant\Auth;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class TenantAdminResetPasswordRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'max:255', 'exists:tenant_admins,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).+$/'],
            'code' => ['required', 'string', 'alpha_num', 'max:10'],
        ];
    }
}
