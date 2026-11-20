<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Requests\Tenant\Shipment;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Shipping\App\Enums\ShipmentStatus;

final class StoreShipmentRequest extends BaseFormRequest
{
    public function validationData(): array
    {
        return [
            ...($this->isJson() ? $this->json()->all() : $this->request->all()),
            'idempotency_key' => $this->header('Idempotency-Key'),
        ];
    }

    public function rules(): array
    {
        return ['order_id' => 'required|integer|min:1', 'shipping_method_id' => 'sometimes|nullable|integer|min:1',
            'carrier' => 'sometimes|nullable|string|max:255', 'tracking_number' => 'sometimes|nullable|string|max:255',
            'tracking_url' => 'sometimes|nullable|url:http,https|max:255',
            'status' => ['sometimes', 'integer', Rule::in([ShipmentStatus::PENDING->value])],
            'idempotency_key' => ['nullable', 'uuid'],
            'tenant_id' => 'prohibited', 'vendor_id' => 'prohibited', 'created_by_id' => 'prohibited', 'created_by_type' => 'prohibited'];
    }

    protected function failedValidation(Validator $validator): void
    {
        parent::failedValidation($validator);
    }
}
