<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Requests\Tenant\InventoryLocation;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Inventory\App\Enums\InventoryLocationType;

class StoreInventoryLocationRequest extends BaseFormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'code'             => ['required', 'string', 'max:50', 'unique:inventory_locations,code'],
            'name'             => ['required', 'array'],
            'name.en'          => ['required', 'string', 'max:255'],
            'name.ar'          => ['nullable', 'string', 'max:255'],
            'type'             => ['required', 'integer', 'in:' . implode(',', InventoryLocationType::values())],
            'tenant_branch_id' => ['nullable', 'integer', 'exists:tenant_branches,id'],
            'is_active'        => ['nullable', 'boolean'],
        ];
    }
}
