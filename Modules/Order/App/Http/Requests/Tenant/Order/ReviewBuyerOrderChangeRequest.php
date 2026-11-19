<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Requests\Tenant\Order;

use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ReviewBuyerOrderChangeRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'decision' => ['required', 'string', 'in:approve,decline'],
            'revision' => ['required', 'integer', 'between:1,2147483647'],
            'reason' => ['required_if:decision,decline', 'nullable', 'string', 'max:500'],
            'tenant_id' => ['prohibited'],
            'order_id' => ['prohibited'],
            'quantity' => ['prohibited'],
            'order_item_id' => ['prohibited'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        parent::failedValidation($validator);
    }
}
