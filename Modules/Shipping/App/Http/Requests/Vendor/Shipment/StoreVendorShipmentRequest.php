<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Requests\Vendor\Shipment;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Shipping\App\Enums\ShipmentStatus;

class StoreVendorShipmentRequest extends BaseFormRequest
{
    public function validationData(): array
    {
        return [...parent::validationData(), 'idempotency_key' => $this->header('Idempotency-Key')];
    }

    public function rules(): array
    {
        return [
            'order_id' => ['required', 'integer'],
            'shipping_method_id' => ['sometimes', 'nullable', 'integer'],
            'carrier' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tracking_number' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tracking_url' => ['sometimes', 'nullable', 'url:http,https', 'max:255'],
            'status' => ['sometimes', 'integer', Rule::in([ShipmentStatus::PENDING->value])],
            'idempotency_key' => ['nullable', 'uuid'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        parent::failedValidation($validator);
    }
}
