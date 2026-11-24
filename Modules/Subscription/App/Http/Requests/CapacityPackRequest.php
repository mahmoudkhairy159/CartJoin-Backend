<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Requests;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class CapacityPackRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return $this->route()->getActionMethod() === 'create' ? [
            'slug' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9-]+$/D'], 'version' => ['required', 'integer', 'min:1'],
            'resource' => ['required', 'in:staff,branches'], 'units' => ['required', 'integer', 'min:1', 'max:1000000'],
            'billing_cycle' => ['required', 'integer', 'in:1,2'], 'currency_code' => ['required', 'in:EGP'],
            'price' => ['required', 'regex:/^\d{1,6}(?:\.\d{1,2})?$/D'], 'is_published' => ['required', 'boolean'],
        ] : ['pack_ids' => ['present', 'array', 'list', 'max:2'], 'pack_ids.*' => ['required', 'integer', 'distinct'], 'tenant_id' => ['prohibited']];
    }
}
