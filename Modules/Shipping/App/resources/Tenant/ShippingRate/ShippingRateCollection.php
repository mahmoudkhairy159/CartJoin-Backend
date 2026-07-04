<?php

declare(strict_types=1);

namespace Modules\Shipping\App\resources\Tenant\ShippingRate;

use Illuminate\Http\Resources\Json\ResourceCollection;

class ShippingRateCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        return [
            'data' => ShippingRateResource::collection($this->collection),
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
