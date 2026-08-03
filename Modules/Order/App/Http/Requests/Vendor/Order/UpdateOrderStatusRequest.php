<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Requests\Vendor\Order;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateOrderStatusRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', 'in:pending,confirmed,processing,shipped,delivered,cancelled,refund_requested,refunded'],
            'comment' => ['nullable', 'string', 'max:500'],
        ];
    }
}
