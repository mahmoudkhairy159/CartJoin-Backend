<?php

declare(strict_types=1);

namespace Modules\Brand\App\Http\Requests\Admin;

use Modules\BaseModule\App\Http\Requests\ExportFilterRequest;

final class ExportBrandsRequest extends ExportFilterRequest
{
    protected const IDS = ['tenantId'];
    protected const FLAGS = ['isActive', 'active', 'status'];
    protected const DATE_RANGE = 'dateRange';

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'nameInitial' => ['nullable', 'string', 'max:100'],
            'websiteUrl' => ['nullable', 'string', 'max:2048'],
        ];
    }
}
