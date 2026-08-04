<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Requests\Vendor\OrderReturn;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\OrderReturn\App\Enums\ReturnItemCondition;
use Modules\OrderReturn\App\Enums\VendorReturnRecommendation;

/**
 * A vendor's advisory verdict on their own lines (REQ-053-003).
 *
 * Every field but the line id is optional: a vendor may record a condition,
 * a recommendation, notes, or any combination. Nothing here can move
 * `ReturnRequest.status` — the service never calls transition() on this path.
 */
class InspectReturnRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.return_item_id' => ['required', 'integer', 'distinct:strict'],
            'items.*.condition' => ['nullable', 'integer', Rule::in(ReturnItemCondition::getValues())],
            'items.*.restock' => ['nullable', 'boolean'],
            'items.*.vendor_recommendation' => ['nullable', 'integer', Rule::in(VendorReturnRecommendation::getValues())],
            'items.*.inspection_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
