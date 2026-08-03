<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Requests\Tenant\PaymentGateway;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdatePaymentGatewayRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'label' => ['sometimes', 'required', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'config' => ['nullable', 'array'],
            'config.*' => ['nullable', 'string'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * Prevent provider change after creation — provider is immutable.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($this->has('provider')) {
                $validator->errors()->add(
                    'provider',
                    __('payment::app.payment-gateways.provider-immutable'),
                );
            }
        });
    }
}
