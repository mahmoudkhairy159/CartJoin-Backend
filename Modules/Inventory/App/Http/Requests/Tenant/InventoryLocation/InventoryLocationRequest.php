<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Requests\Tenant\InventoryLocation;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Inventory\App\Enums\InventoryLocationType;

abstract class InventoryLocationRequest extends BaseFormRequest
{
    protected function locationRules(?int $locationId = null): array
    {
        $tenantId = app(TenantContextInterface::class)->id();
        $code = Rule::unique('inventory_locations', 'code')->where('tenant_id', $tenantId);
        if ($locationId !== null) {
            $code->ignore($locationId);
        }
        $presence = $locationId === null ? 'required' : 'sometimes';

        return [
            'code' => ['bail', $presence, 'string', 'max:50', $code],
            'name' => [$presence, 'array'],
            'name.en' => [$presence, 'string', 'max:255'],
            'name.ar' => ['nullable', 'string', 'max:255'],
            'type' => [$presence, 'integer', Rule::in(InventoryLocationType::values())],
            'tenant_branch_id' => [
                'bail', 'nullable', 'integer', Rule::exists('tenant_branches', 'id')->where('tenant_id', $tenantId),
            ],
            'is_active' => [$locationId === null ? 'nullable' : 'sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.unique' => __('inventory::app.location-code-taken'),
            'tenant_branch_id.exists' => __('inventory::app.branch-outside-store'),
        ];
    }
}
