<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Admin\Tenant;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ChangeTenantLifecycleRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'action' => ['required', 'in:suspend,reactivate,archive'],
            'reason' => ['required', 'string', 'max:500'],
            'expected_version' => ['required', 'integer', 'min:1'],
        ];
    }
}
