<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Requests\Admin\Order;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;

final class ListOrderDropdownRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'tenantId' => ['sometimes', 'required', 'integer', 'min:1'],
            'vendorId' => ['sometimes', 'required', 'integer', 'min:1'],
            'userId' => ['sometimes', 'required', 'integer', 'min:1'],
            'currencyId' => ['sometimes', 'required', 'integer', 'min:1'],
            'status' => ['sometimes', 'required', Rule::enum(OrderStatus::class)],
            'paymentStatus' => ['sometimes', 'required', Rule::enum(PaymentStatus::class)],
            'dateRange' => ['sometimes', 'array', 'list', 'size:2'],
            'dateRange.*' => ['required', 'date'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
