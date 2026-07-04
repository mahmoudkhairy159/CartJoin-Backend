<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Requests\Vendor\InventoryAdjustment;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreInventoryAdjustmentRequest extends BaseFormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'reason'                   => ['required', 'string', 'max:255'],
            'notes'                    => ['nullable', 'string'],
            'items'                    => ['required', 'array', 'min:1'],
            'items.*.variant_id'       => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.quantity_change'  => ['required', 'integer', 'not_in:0'],
        ];
    }
}
