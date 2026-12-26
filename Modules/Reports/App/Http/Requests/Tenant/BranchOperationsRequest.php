<?php

declare(strict_types=1);

namespace Modules\Reports\App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;

final class BranchOperationsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'branch_id' => ['sometimes', 'integer', 'min:1'],
            'tenant_id' => ['prohibited'],
        ];
    }

    public function branchId(): ?int
    {
        $branchId = $this->validated('branch_id');

        return $branchId === null ? null : (int) $branchId;
    }
}
