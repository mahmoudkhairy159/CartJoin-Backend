<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\Tenant;

use Modules\Auth\App\Traits\NormalizesPhoneIdentity;
use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class AuthUpdateTenantAdminRequest extends BaseFormRequest
{
    use NormalizesPhoneIdentity;

    public function rules(): array
    {
        $tenantId = app(TenantContextInterface::class)->id();
        $adminId = auth('tenant-api')->id();

        return [
            'name' => ['required', 'string', 'min:3', 'max:256'],
            'username' => ['nullable', 'string', 'min:3', 'max:255', Rule::unique('tenant_admins', 'username')->where('tenant_id', $tenantId)->ignore($adminId)],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('tenant_admins', 'email')->where('tenant_id', $tenantId)->ignore($adminId)],
            'phone' => ['required', 'string', 'max:255', Rule::unique('tenant_admins', 'phone')->where('tenant_id', $tenantId)->ignore($adminId)],
            'image' => ['sometimes', 'image', 'mimes:jpeg,png,jpg,svg', 'max:15000'],
            'birth_date' => ['nullable', 'date'],
        ];
    }
}
