<?php

declare(strict_types=1);

namespace Modules\Shipping\App\resources\Tenant\ShippingZone;

use Illuminate\Http\Resources\Json\ResourceCollection;

class ShippingZoneCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        return [
            'data' => ShippingZoneResource::collection($this->collection),
            'pagination' => [
                'total' => $this->total(),
                'per_page' => $this->perPage(),
                'current_page' => $this->currentPage(),
                'last_page' => $this->lastPage(),
                'from' => $this->firstItem(),
                'to' => $this->lastItem(),
            ],
        ];
    }
}
