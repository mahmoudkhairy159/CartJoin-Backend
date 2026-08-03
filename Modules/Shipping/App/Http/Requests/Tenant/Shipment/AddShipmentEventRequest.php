<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Requests\Tenant\Shipment;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Shipping\App\Enums\ShipmentStatus;

class AddShipmentEventRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['required', 'integer', Rule::in(ShipmentStatus::values())],
            'description' => ['sometimes', 'nullable', 'string'],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'occurred_at' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
