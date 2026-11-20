<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Requests\User\OrderReturn;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

/**
 * The order is resolved from the nested route ({order}) and re-checked
 * against the caller's own ownership; `tenant_id`, `user_id` and `order_id`
 * are never accepted from the body.
 *
 * `distinct:strict` on order_item_id rejects a payload that names the same
 * line twice. ReturnService::mergeDuplicateLines() would collapse it anyway,
 * but a silent merge hides a client bug that a 422 makes obvious.
 */
class StoreReturnRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'refund_method' => ['nullable', 'integer', 'in:1,2'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.order_item_id' => ['required', 'integer', 'distinct:strict'],
            'lines.*.quantity' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
