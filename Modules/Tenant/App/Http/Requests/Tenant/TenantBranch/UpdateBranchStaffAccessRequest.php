<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Tenant\TenantBranch;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class UpdateBranchStaffAccessRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'restricted' => ['required', 'boolean'],
            'branch_ids' => ['present', 'array', 'max:100'],
            'branch_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ];
    }
}
