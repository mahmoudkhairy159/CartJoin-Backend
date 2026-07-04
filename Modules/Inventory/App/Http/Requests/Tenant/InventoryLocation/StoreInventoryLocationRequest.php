<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Requests\Tenant\InventoryLocation;

use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Inventory\App\Enums\InventoryLocationType;

class StoreInventoryLocationRequest extends BaseFormRequest
{


    public function rules(): array
    {
        $tenantId = Auth::guard('tenant-api')->user()?->tenant_id;

        return [
            'code' => [
                'required', 'string', 'max:50',
                // Per-tenant uniqueness (constitution: uniques are per-tenant, not global).
                function (string $attribute, mixed $value, Closure $fail) use ($tenantId) {
                    $exists = DB::table('inventory_locations')
                        ->where('tenant_id', $tenantId)
                        ->where('code', $value)
                        ->exists();

                    if ($exists) {
                        $fail('The code has already been taken for this tenant.');
                    }
                },
            ],
            'name' => ['required', 'array'],
            'name.en' => ['required', 'string', 'max:255'],
            'name.ar' => ['nullable', 'string', 'max:255'],
            'type' => ['required', 'integer', 'in:'.implode(',', InventoryLocationType::values())],
            'tenant_branch_id' => ['nullable', 'integer', 'exists:tenant_branches,id'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
