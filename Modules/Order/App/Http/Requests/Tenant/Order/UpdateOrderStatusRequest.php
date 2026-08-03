<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Requests\Tenant\Order;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Order\App\Enums\OrderStatus;

class UpdateOrderStatusRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(OrderStatus::getValues())],
            'comment' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
