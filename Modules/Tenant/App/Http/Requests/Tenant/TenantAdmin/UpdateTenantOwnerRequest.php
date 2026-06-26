<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Tenant\TenantAdmin;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateTenantOwnerRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'owner_ids'   => ['required', 'array'],
            'owner_ids.*' => ['integer', 'exists:tenant_admins,id'],
        ];
    }
}
