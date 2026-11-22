<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Tenant;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ClaimTenantDomainRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['hostname' => ['required', 'string', 'max:253']];
    }
}
