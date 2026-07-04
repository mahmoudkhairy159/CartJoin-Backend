<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Requests\Tenant\InventoryLocation;

use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Inventory\App\Enums\InventoryLocationType;

class UpdateInventoryLocationRequest extends BaseFormRequest
{


    public function rules(): array
    {
        $locationId = $this->route('location')?->id ?? $this->route('location') ?? $this->route('id');
        $tenantId = Auth::guard('tenant-api')->user()?->tenant_id;

        return [
            'code' => [
                'sometimes', 'string', 'max:50',
                // Per-tenant uniqueness, ignoring the row being updated.
                function (string $attribute, mixed $value, Closure $fail) use ($locationId, $tenantId) {
                    if ($value === null) {
                        return;
                    }
                    $exists = DB::table('inventory_locations')
                        ->where('tenant_id', $tenantId)
                        ->where('code', $value)
                        ->where('id', '!=', $locationId)
                        ->exists();

                    if ($exists) {
                        $fail('The code has already been taken for this tenant.');
                    }
                },
            ],
            'name' => ['sometimes', 'array'],
            'name.en' => ['sometimes', 'string', 'max:255'],
            'name.ar' => ['nullable', 'string', 'max:255'],
            'type' => ['sometimes', 'integer', 'in:'.implode(',', InventoryLocationType::values())],
            'tenant_branch_id' => ['nullable', 'integer', 'exists:tenant_branches,id'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
