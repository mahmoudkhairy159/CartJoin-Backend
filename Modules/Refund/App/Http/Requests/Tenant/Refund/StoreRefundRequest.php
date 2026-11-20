<?php

declare(strict_types=1);

namespace Modules\Refund\App\Http\Requests\Tenant\Refund;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreRefundRequest extends BaseFormRequest
{
    /**
     * The target order is resolved from the nested route ({order}), not
     * from the request body — tenant_id/order_id never come from user input.
     */
    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.order_item_id' => ['required', 'integer', 'distinct:strict'],
            'lines.*.quantity' => ['nullable', 'integer', 'min:0'],
            'amount' => ['required', 'string', 'regex:/^(?!0(\.0{1,2})?$)\d+(\.\d{1,2})?$/'],
            'method' => ['nullable', 'string', 'in:gateway,wallet'],
            'reason' => ['nullable', 'string', 'max:1000'],
            // Client-supplied idempotency token: a retried/duplicated
            // request with the same key returns the original refund legs
            // instead of allocating a second time (BUG-004). REQUIRED since
            // BE-1 — an optional key let a double-click allocate and pay
            // out twice with no replay protection at all.
            'idempotency_key' => ['required', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'idempotency_key.required' => __('refund::app.refunds.idempotency-key-required'),
        ];
    }
}
