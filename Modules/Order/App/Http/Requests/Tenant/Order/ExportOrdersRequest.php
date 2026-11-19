<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Requests\Tenant\Order;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Enums\ShippingStatus;

final class ExportOrdersRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'request_key' => ['sometimes', 'required', 'uuid'],
            'search' => ['sometimes', 'required', 'string', 'max:200'],
            'status' => ['sometimes', 'required', Rule::enum(OrderStatus::class)],
            'paymentStatus' => ['sometimes', 'required', Rule::enum(PaymentStatus::class)],
            'shippingStatus' => ['sometimes', 'required', Rule::enum(ShippingStatus::class)],
            'userId' => ['sometimes', 'required', 'integer', 'min:1'],
            'vendorId' => ['sometimes', 'required', 'integer', 'min:1'],
            'currencyId' => ['sometimes', 'required', 'integer', 'min:1'],
            'couponId' => ['sometimes', 'required', 'integer', 'min:1'],
            'productId' => ['sometimes', 'required', 'integer', 'min:1'],
            'amountRange' => ['sometimes', 'array', 'size:2'],
            'amountRange.*' => ['numeric', 'min:0'],
            'dateRange' => ['sometimes', 'array', 'size:2'],
            'dateRange.*' => ['date_format:Y-m-d'],
            'selected_ids' => ['sometimes', 'required', 'array', 'min:1', 'max:100'],
            'selected_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'errors' => $validator->errors(),
            'message' => $validator->errors()->first(),
            'statusCode' => 422,
        ], 422));
    }
}
