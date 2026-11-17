<?php

declare(strict_types=1);

namespace Modules\User\App\Http\Requests\Tenant\User;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateUserRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'is_active' => ['required', 'integer', 'in:0,1'],
            'blocked' => ['required', 'integer', 'in:0,1'],
            'name' => ['prohibited'], 'username' => ['prohibited'],
            'email' => ['prohibited'], 'phone' => ['prohibited'],
            'password' => ['prohibited'], 'password_confirmation' => ['prohibited'],
            'tenant_id' => ['prohibited'], 'image' => ['prohibited'],
        ];
    }
}
