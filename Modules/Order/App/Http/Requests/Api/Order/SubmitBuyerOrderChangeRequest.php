<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Requests\Api\Order;

use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class SubmitBuyerOrderChangeRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'in:1'],
            'request_key' => ['required', 'uuid'],
            'order_item_id' => ['required', 'integer', 'min:1'],
            'quantity' => ['required', 'integer', 'between:1,2147483647'],
            'reason' => ['required', 'string', 'max:500'],
            'tenant_id' => ['prohibited'],
            'buyer_id' => ['prohibited'],
            'user_id' => ['prohibited'],
            'invoice_id' => ['prohibited'],
            'order_id' => ['prohibited'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        parent::failedValidation($validator);
    }
}
