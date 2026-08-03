<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Requests\Vendor\ShipmentLabel;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

/**
 * Vendor-portal label creation. Mirrors the Tenant StoreShipmentLabelRequest:
 * the manual path uploads a label file + optional tracking number; the
 * carrier-driven path (REQ-048-002) ignores these fields and populates them
 * from CarrierInterface::purchaseLabel() instead.
 */
class StoreVendorShipmentLabelRequest extends BaseFormRequest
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
