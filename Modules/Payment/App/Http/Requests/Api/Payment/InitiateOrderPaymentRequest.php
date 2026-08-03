<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Requests\Api\Payment;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Payment\App\Enums\PaymentGatewayProvider;

class InitiateOrderPaymentRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            // Optional: omitting it falls back to the tenant's default
            // (lowest sort_order) gateway. Whether the chosen provider is
            // actually enabled for this tenant is settled in the service,
            // which owns that lookup — this rule only rejects values that
            // are not payment providers at all.
            'payment_gateway' => [
                'nullable',
                'string',
                Rule::in(PaymentGatewayProvider::selectableValues()),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'payment_gateway.in' => __('payment::app.payment.invalid-gateway'),
        ];
    }
}
