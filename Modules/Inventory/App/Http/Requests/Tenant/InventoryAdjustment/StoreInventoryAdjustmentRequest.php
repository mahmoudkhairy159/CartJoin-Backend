<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Requests\Tenant\InventoryAdjustment;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Inventory\App\Contracts\InventoryAdjustmentServiceInterface;

class StoreInventoryAdjustmentRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_id' => ['bail', 'required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity_change' => ['required', 'integer', 'not_in:0'],
        ];
    }

    public function after(InventoryAdjustmentServiceInterface $adjustments, TenantContextInterface $context): array
    {
        return [function (Validator $validator) use ($adjustments, $context): void {
            $items = $this->input('items');
            if (! is_array($items)) {
                return;
            }

            $ids = [];
            foreach ($items as $index => $item) {
                if (! $validator->errors()->has("items.{$index}.variant_id") && isset($item['variant_id'])) {
                    $ids[$index] = (int) $item['variant_id'];
                }
            }

            foreach ($adjustments->unavailableTenantVariantLines((int) $context->id(), $ids) as $index) {
                $validator->errors()->add("items.{$index}.variant_id", __('inventory::app.unavailable-variant'));
            }
        }];
    }
}
