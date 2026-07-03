<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\Tenant\Attribute;

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Product\App\Enums\AttributeType;

class StoreAttributeRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $tenantId = $this->resolvedTenantId();

        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'integer', 'in:'.implode(',', AttributeType::values())],
            'attribute_group_id' => ['nullable', 'integer', Rule::exists('attribute_groups', 'id')->where('tenant_id', $tenantId)],
            'is_filterable' => ['nullable', 'in:0,1,true,false'],
            'is_required' => ['nullable', 'in:0,1,true,false'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'values' => ['nullable', 'array'],
            'values.*.label' => ['required_with:values', 'string', 'max:255'],
            'values.*.value' => ['required_with:values', 'string', 'max:255'],
            'values.*.color_hex' => ['nullable', 'string', 'max:7'],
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
