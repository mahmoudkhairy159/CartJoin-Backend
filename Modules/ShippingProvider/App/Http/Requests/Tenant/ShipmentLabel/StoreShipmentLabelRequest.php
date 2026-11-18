<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Requests\Tenant\ShipmentLabel;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreShipmentLabelRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'label' => ['sometimes', 'file', 'mimes:pdf,zpl,png,jpg,jpeg', 'max:10240'],
            'provider_id' => ['required', 'integer', 'exists:shipping_providers,id'],
            'tracking_number' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
