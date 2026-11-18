<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Requests\Tenant\PaymentGateway;

use Modules\Payment\App\Enums\PaymentGatewayProviderCode;
use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Models\PaymentGateway;

class StorePaymentGatewayRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'provider' => [
                'required',
                'string',
                Rule::in(PaymentGatewayProvider::selectableValues()),
            ],
            'label' => ['required', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
            'config' => ['nullable', 'array'],
            'config.*' => ['nullable', 'string'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * Ensure the tenant does not already have a gateway for this provider.
     * Each provider may only be configured once per tenant.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $tenantId = app(TenantContextInterface::class)->id();
            $provider = $this->input('provider');

            if ($tenantId === null || $provider === null) {
                return;
            }

            $exists = PaymentGateway::where('tenant_id', $tenantId)
                ->where('provider', PaymentGatewayProviderCode::tryFromWire($provider)?->value ?? 0)
                ->exists();

            if ($exists) {
                $validator->errors()->add(
                    'provider',
                    __('payment::app.payment-gateways.provider-already-configured'),
                );
            }
        });
    }
}
