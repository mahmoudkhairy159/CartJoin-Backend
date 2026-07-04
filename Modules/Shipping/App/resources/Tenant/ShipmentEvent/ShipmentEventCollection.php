<?php

declare(strict_types=1);

namespace Modules\Shipping\App\resources\Tenant\ShipmentEvent;

use Illuminate\Http\Resources\Json\ResourceCollection;

class ShipmentEventCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        return [
            'data' => ShipmentEventResource::collection($this->collection),
        ];
    }
}
