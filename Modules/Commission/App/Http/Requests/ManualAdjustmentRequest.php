<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Requests;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Commission\App\Enums\CommissionAdjustmentType;

abstract class ManualAdjustmentRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $allowedTypes = array_diff(CommissionAdjustmentType::getValues(), CommissionAdjustmentType::systemOnly());
        $reference = ['nullable', 'integer', 'min:1'];

        return [
            'vendor_id' => ['required', 'integer', 'min:1'],
            'currency_id' => ['required', 'integer', 'min:1', Rule::exists('currencies', 'id')],
            // DECIMAL(12, 2), signed and non-zero, without floating point conversion.
            'amount' => ['bail', 'required', 'string', 'regex:/^-?0*\d{1,10}(\.\d{1,2})?$/D', 'not_regex:/^-?0+(\.0+)?$/D'],
            'type' => ['required', 'integer', Rule::in($allowedTypes)],
            'reason' => ['required', 'string', 'max:2000', 'not_in:0'],
            'order_id' => $reference,
            'order_item_id' => $reference,
            'order_item_commission_id' => $reference,
            'metadata' => ['nullable', 'array'],
            'metadata.*' => ['nullable'],
        ];
    }
}
