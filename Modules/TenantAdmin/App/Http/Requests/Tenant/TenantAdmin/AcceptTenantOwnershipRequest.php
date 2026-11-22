<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Http\Requests\Tenant\TenantAdmin;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class AcceptTenantOwnershipRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['current_password' => ['required', 'string', 'max:255']];
    }
}
