<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Requests\Tenant\InventoryAdjustment;

use App\Contracts\Tenancy\TenantContextInterface;
use Closure;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreInventoryAdjustmentRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $tenantId = app(TenantContextInterface::class)->id();

        return [
            'reason' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            // Per-tenant variant existence (constitution: cross-tenant isolation).
            'items.*.variant_id' => [
                'required', 'integer',
                function (string $attribute, mixed $value, Closure $fail) use ($tenantId) {
                    $exists = DB::table('product_variants')
                        ->where('id', $value)
                        ->where('tenant_id', $tenantId)
                        ->exists();

                    if (! $exists) {
                        $fail('The selected variant does not belong to this tenant.');
                    }
                },
            ],
            'items.*.quantity_change' => ['required', 'integer', 'not_in:0'],
        ];
    }
}
