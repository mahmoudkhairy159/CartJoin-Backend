<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Http\Requests\Tenant\TenantAdmin;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class TransferTenantOwnershipRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'admin_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:500'],
            'current_password' => ['required', 'string', 'max:255'],
        ];
    }
}
