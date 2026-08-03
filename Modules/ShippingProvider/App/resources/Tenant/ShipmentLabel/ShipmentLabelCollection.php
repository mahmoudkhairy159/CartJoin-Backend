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
