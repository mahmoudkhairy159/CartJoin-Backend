<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Requests\Tenant\OrderReturn;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\OrderReturn\App\Enums\ReturnItemCondition;

/**
 * The inspection payload that accompanies approved → received.
 *
 * `quantity_received` may be 0 — a line the customer promised but never sent
 * back is a legitimate inspection result, and recording it as zero is what
 * keeps it out of the refund (ReturnService::issueRefund skips zero lines).
 *
 * Lines the caller does not own are ignored by the service rather than
 * rejected here; validation only guarantees the shape.
 */
class MarkReceivedRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.return_item_id' => ['required', 'integer', 'distinct:strict'],
            'items.*.quantity_received' => ['required', 'integer', 'min:0'],
            'items.*.condition' => ['required', 'integer', Rule::in(ReturnItemCondition::getValues())],
            'items.*.restock' => ['nullable', 'boolean'],
        ];
    }
}
