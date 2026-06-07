<?php

namespace Modules\Vehicle\App\resources\Admin\VehicleModel;

use Illuminate\Http\Resources\Json\ResourceCollection;

class VehicleModelDropdownCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'data' => VehicleModelDropdownResource::collection($this->collection),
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
