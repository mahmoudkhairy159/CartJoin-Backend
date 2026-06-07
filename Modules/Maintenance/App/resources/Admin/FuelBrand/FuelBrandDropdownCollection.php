<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\resources\Admin\FuelBrand;

use Illuminate\Http\Resources\Json\ResourceCollection;

class FuelBrandDropdownCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        return [
            'data' => FuelBrandDropdownResource::collection($this->collection),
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
