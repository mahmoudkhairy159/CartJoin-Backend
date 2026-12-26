<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Admin;

use Modules\BaseModule\App\Http\Requests\ExportFilterRequest;

final class ExportTenantBranchesRequest extends ExportFilterRequest
{
    protected const IDS = ['tenantId'];

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => ['nullable', 'integer'],
        ];
    }
}
