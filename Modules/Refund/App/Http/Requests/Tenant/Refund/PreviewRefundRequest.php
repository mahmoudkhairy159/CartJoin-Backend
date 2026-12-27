<?php

declare(strict_types=1);

namespace Modules\Refund\App\Http\Requests\Tenant\Refund;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class PreviewRefundRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'method' => ['nullable', 'string', 'in:gateway,wallet'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.order_item_id' => ['required', 'integer', 'distinct:strict'],
            'lines.*.quantity' => ['nullable', 'integer', 'min:0'],
            'amount' => ['required', 'string', 'regex:/^(?!0+(?:\.0{1,2})?$)\d+(?:\.\d{1,2})?$/D'],
        ];
    }
}
