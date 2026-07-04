<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Requests\Tenant\ProviderRateQuote;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreProviderRateQuoteRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'provider_id' => ['required', 'integer', 'exists:shipping_providers,id'],
            'currency_id' => ['required', 'integer', 'exists:currencies,id'],
            'shipment_id' => ['sometimes', 'integer', 'nullable'],
            'amount' => ['required', 'numeric', 'min:0'],
            'expires_at' => ['sometimes', 'nullable', 'date', 'after:now'],
            'metadata' => ['sometimes', 'array'],
        ];
    }
}
