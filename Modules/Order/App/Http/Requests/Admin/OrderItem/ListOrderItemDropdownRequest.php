<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Requests\Admin\OrderItem;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ListOrderItemDropdownRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'orderId' => ['required', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:255'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
