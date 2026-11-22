<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Admin\Tenant;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class OpenTenantSupportSessionRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:5', 'max:500']];
    }
}
