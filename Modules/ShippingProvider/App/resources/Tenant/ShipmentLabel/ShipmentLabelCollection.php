<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\resources\Tenant\ShipmentLabel;

use Illuminate\Http\Resources\Json\ResourceCollection;

class ShipmentLabelCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        // The controller already supplies the response envelope. Keep this
        // shipment's unpaginated labels as its data array, without a second
        // data object that dashboard list components cannot render.
        return ShipmentLabelResource::collection($this->collection)->resolve($request);
    }
}
