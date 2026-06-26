<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Http\Requests\Tenant\TenantAdmin;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateTenantAdminFcmTokenRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'token' => ['required', 'string'],
            'device_id' => ['nullable', 'string'],
        ];
    }
}
