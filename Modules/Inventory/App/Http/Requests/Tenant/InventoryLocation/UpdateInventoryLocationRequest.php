<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Requests\Tenant\InventoryLocation;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Inventory\App\Enums\InventoryLocationType;

class UpdateInventoryLocationRequest extends BaseFormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        $locationId = $this->route('location') ?? $this->route('id');

        return [
            'code'             => ['sometimes', 'string', 'max:50', 'unique:inventory_locations,code,' . $locationId],
            'name'             => ['sometimes', 'array'],
            'name.en'          => ['sometimes', 'string', 'max:255'],
            'name.ar'          => ['nullable', 'string', 'max:255'],
            'type'             => ['sometimes', 'integer', 'in:' . implode(',', InventoryLocationType::values())],
            'tenant_branch_id' => ['nullable', 'integer', 'exists:tenant_branches,id'],
            'is_active'        => ['sometimes', 'boolean'],
        ];
    }
}
