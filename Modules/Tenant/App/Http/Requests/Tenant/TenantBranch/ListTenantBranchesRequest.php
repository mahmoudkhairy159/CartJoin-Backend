<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Tenant\TenantBranch;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Tenant\App\Enums\TenantBranchStatus;

final class ListTenantBranchesRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return $this->user('tenant-api') !== null;
    }

    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'integer', Rule::enum(TenantBranchStatus::class)],
            'search' => ['nullable', 'string', 'max:255'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function filters(): array
    {
        return $this->safe()->only(['status', 'search']);
    }
}
