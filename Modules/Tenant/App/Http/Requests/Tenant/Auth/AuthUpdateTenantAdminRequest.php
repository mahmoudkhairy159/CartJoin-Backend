<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Tenant\Auth;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class AuthUpdateTenantAdminRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:256'],
            'username' => ['nullable', 'string', 'min:3', 'max:256', 'unique:tenant_admins,username,'.auth('tenant-api')->id()],
            'email' => ['required', 'email', 'max:255', 'unique:tenant_admins,email,'.auth('tenant-api')->id()],
            'phone' => ['required', 'string', 'max:255', 'unique:tenant_admins,phone,'.auth('tenant-api')->id()],
            'image' => ['sometimes', 'image', 'mimes:jpeg,png,jpg,svg', 'max:15000'],
            'birth_date' => ['nullable', 'date'],
        ];
    }
}
