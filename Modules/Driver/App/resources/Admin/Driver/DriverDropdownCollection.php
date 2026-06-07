<?php

namespace Modules\Driver\App\resources\Admin\Driver;

use Illuminate\Http\Resources\Json\ResourceCollection;

class DriverDropdownCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        return [
            'data' => DriverDropdownResource::collection($this->collection),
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
