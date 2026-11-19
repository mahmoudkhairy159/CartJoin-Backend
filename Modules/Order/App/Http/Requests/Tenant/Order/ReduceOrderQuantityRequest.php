<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Requests\Tenant\Order;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ReduceOrderQuantityRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'expected_revision' => ['required', 'integer', 'min:0'],
            'command_id' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*' => ['required', 'array:order_item_id,quantity'],
            'lines.*.order_item_id' => ['required', 'integer', 'min:1', 'distinct'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:2147483647'],
        ];
    }
}
