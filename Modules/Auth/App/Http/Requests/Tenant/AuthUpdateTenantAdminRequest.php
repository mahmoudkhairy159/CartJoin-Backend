<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\Tenant;

use Modules\Auth\App\Traits\NormalizesPhoneIdentity;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class AuthUpdateTenantAdminRequest extends BaseFormRequest
{
    use NormalizesPhoneIdentity;

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:256'],
            'username' => ['nullable', 'string', 'min:3', 'max:256', 'unique:tenant_admins,username,'.auth('tenant-api')->id()],
            'email' => ['nullable', 'email', 'max:255', 'unique:tenant_admins,email,'.auth('tenant-api')->id()],
            'phone' => ['required', 'string', 'max:255', 'unique:tenant_admins,phone,'.auth('tenant-api')->id()],
            'image' => ['sometimes', 'image', 'mimes:jpeg,png,jpg,svg', 'max:15000'],
            'birth_date' => ['nullable', 'date'],
        ];
    }
}
