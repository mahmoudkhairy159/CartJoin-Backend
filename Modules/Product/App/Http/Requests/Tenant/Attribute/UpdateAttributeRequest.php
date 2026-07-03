<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\Tenant\Attribute;

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Product\App\Enums\AttributeType;

class UpdateAttributeRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $tenantId = $this->resolvedTenantId();

        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'type' => ['sometimes', 'integer', 'in:'.implode(',', AttributeType::values())],
            'attribute_group_id' => ['nullable', 'integer', Rule::exists('attribute_groups', 'id')->where('tenant_id', $tenantId)],
            'is_filterable' => ['nullable', 'in:0,1,true,false'],
            'is_required' => ['nullable', 'in:0,1,true,false'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }

    protected function resolvedTenantId(): ?int
    {
        foreach (['tenant-api', 'user-api', 'vendor-api'] as $guard) {
            if (Auth::guard($guard)->check()) {
                return (int) Auth::guard($guard)->user()->tenant_id;
            }
        }

        return null;
    }
}
