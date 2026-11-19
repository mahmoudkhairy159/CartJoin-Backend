<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Requests\User\Invoice;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Invoice\App\Enums\InvoiceStatus;

class InvoiceIndexRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'integer', Rule::in(InvoiceStatus::getValues())],
            'invoiceable_type' => ['sometimes', 'string', 'max:255'],
            'issued_at_range' => ['sometimes', 'array', 'size:2'],
            'issued_at_range.*' => ['date'],
            'order_reference' => ['nullable', 'string', 'max:100'],
            'order_id' => ['sometimes', 'integer', 'min:1'],
            'order_state' => ['nullable', Rule::in(['open', 'delivered', 'cancelled', 'returnable'])],
        ];
    }
}
