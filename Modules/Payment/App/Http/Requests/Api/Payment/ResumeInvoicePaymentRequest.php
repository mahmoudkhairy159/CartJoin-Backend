<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Requests\Api\Payment;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Payment\App\Enums\PaymentGatewayProvider;

final class ResumeInvoicePaymentRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'provider' => ['nullable', 'string', Rule::in([...PaymentGatewayProvider::selectableValues(), 'paymob_apple_pay'])],
        ];
    }
}
