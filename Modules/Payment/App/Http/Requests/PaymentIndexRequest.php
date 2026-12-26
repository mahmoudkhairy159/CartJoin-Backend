<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Requests;

use App\Support\FinanceListFilters;
use App\Support\ListDateRange;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;

abstract class PaymentIndexRequest extends ListQueryRequest
{
    public function rules(): array
    {
        $id = ['sometimes', 'required', 'integer', 'min:1'];

        return [
            ...parent::rules(),
            'status' => ['nullable', 'string', Rule::enum(PaymentStatus::class)],
            'provider' => ['nullable', 'string', Rule::enum(PaymentGatewayProvider::class)],
            'orderId' => $id,
            'invoiceId' => $id,
            'paymentId' => $id,
            'paymentIntentId' => $id,
            'userId' => $id,
            'currencyId' => $id,
            'tenantId' => $id,
            'per_page' => ['sometimes', 'integer'],
            ...$this->amountRules(),
            ...ListDateRange::rules(),
        ];
    }

    public function after(): array
    {
        return [...parent::after(), FinanceListFilters::validate(...)];
    }
}
