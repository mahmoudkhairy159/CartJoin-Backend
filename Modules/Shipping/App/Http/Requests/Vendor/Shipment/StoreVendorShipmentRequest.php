<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Requests\Vendor\Shipment;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreVendorShipmentRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'order_id' => ['required', 'integer'],
            'shipping_method_id' => ['sometimes', 'nullable', 'integer'],
            'carrier' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tracking_number' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tracking_url' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'string', 'in:pending,picked,packed,dispatched,in_transit,delivered,returned'],
        ];
    }
}
