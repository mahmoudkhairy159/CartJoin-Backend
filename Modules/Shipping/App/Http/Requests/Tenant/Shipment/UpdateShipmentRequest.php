<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Requests\Tenant\Shipment;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Shipping\App\Enums\ShipmentStatus;

class UpdateShipmentRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'integer', Rule::in(ShipmentStatus::values())],
            'carrier' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tracking_number' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tracking_url' => ['sometimes', 'nullable', 'url:http,https', 'max:255'],
        ];
    }
}
