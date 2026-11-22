<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Http\Requests\Tenant\TenantAdmin;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class AcceptTenantAdminInvitationRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed', 'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).+$/'],
        ];
    }
}
