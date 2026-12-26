<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Admin;

use Modules\BaseModule\App\Http\Requests\ExportFilterRequest;

final class ExportTenantsRequest extends ExportFilterRequest
{
    protected const IDS = ['vendorId', 'exactId'];
    protected const FLAGS = ['isActive'];

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'type' => ['nullable', 'integer'],
        ];
    }
}
