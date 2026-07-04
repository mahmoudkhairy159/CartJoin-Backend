<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Requests\Tenant\Shipment;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateShipmentRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::in([
                'pending', 'picked', 'packed', 'dispatched',
                'in_transit', 'delivered', 'returned',
            ])],
            'carrier' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tracking_number' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tracking_url' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
