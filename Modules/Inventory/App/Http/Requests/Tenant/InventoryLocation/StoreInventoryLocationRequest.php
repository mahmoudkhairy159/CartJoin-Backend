<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Requests\Tenant\InventoryLocation;

use App\Contracts\Tenancy\TenantContextInterface;
use Closure;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Inventory\App\Enums\InventoryLocationType;

class StoreInventoryLocationRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $tenantId = app(TenantContextInterface::class)->id();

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
            'tenant_branch_id' => [
                'nullable', 'integer',
                // Per-tenant scoping (constitution Principle I): a location may
                // only be linked to a branch owned by the same tenant, never a
                // cross-tenant branch id.
                function (string $attribute, mixed $value, Closure $fail) use ($tenantId) {
                    if ($value === null) {
                        return;
                    }
                    $exists = DB::table('tenant_branches')
                        ->where('id', $value)
                        ->where('tenant_id', $tenantId)
                        ->exists();

                    if (! $exists) {
                        $fail('The selected branch does not belong to this tenant.');
                    }
                },
            ],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
