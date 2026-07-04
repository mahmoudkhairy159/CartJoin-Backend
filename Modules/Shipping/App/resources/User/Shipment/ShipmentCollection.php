<?php

declare(strict_types=1);

namespace Modules\Shipping\App\resources\User\Shipment;

use Illuminate\Http\Resources\Json\ResourceCollection;

class ShipmentCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        return [
            'data' => ShipmentResource::collection($this->collection),
        ];
    }
}
