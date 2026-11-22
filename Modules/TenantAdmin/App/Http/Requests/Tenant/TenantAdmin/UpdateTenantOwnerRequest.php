<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Http\Requests\Tenant\TenantAdmin;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateTenantOwnerRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'owner_ids' => ['required', 'array', 'size:1'],
            'owner_ids.*' => ['required', 'integer', Rule::exists('tenant_admins', 'id')
                ->where('tenant_id', app(TenantContextInterface::class)->id())
                ->where('is_active', 1)
                ->where('blocked', 0)
                ->whereNull('deleted_by_user_at')],
        ];
    }
}
