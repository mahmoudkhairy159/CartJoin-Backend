<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\resources\Admin\GasStation;

use Illuminate\Http\Resources\Json\ResourceCollection;

class GasStationDropdownCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        return [
            'data' => GasStationDropdownResource::collection($this->collection),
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
