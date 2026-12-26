<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Vendor\TenantVendor;

use Modules\BaseModule\App\Http\Requests\ListQueryRequest;

final class ListTenantWorkspacesRequest extends ListQueryRequest
{
    public function rules(): array
    {
        return [
            ...array_intersect_key(parent::rules(), ['page' => true, 'per_page' => true]),
            ...$this->idRules('selected_tenant_id'),
        ];
    }
}
