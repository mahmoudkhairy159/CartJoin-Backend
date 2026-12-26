<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Requests\Tenant\PaymentGateway;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;
use Modules\Payment\App\Enums\PaymentGatewayProvider;

final class ListPaymentGatewaysRequest extends ListQueryRequest
{
    public function validationData(): array
    {
        $data = parent::validationData();
        $value = $data['isActive'] ?? null;
        if (is_string($value) && $value !== '') {
            $data['isActive'] = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $value;
        }

        return $data;
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'provider' => ['nullable', 'string', Rule::enum(PaymentGatewayProvider::class)],
            'isActive' => ['nullable', 'boolean'],
        ];
    }
}
