<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\resources\Tenant\ShipmentLabel;

use Illuminate\Http\Resources\Json\ResourceCollection;

class ShipmentLabelCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        return [
            'data' => ShipmentLabelResource::collection($this->collection),
        ];
    }
}
