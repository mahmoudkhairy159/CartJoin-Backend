<?php

namespace Modules\Vehicle\App\resources\Api\Vehicle;

use Illuminate\Http\Resources\Json\JsonResource;

class VehicleTypeGroupedResource extends JsonResource
{
    public function toArray($request)
    {
        $year = is_array($this->resource) ? ($this->resource['year'] ?? null) : $this->year;
        $types = is_array($this->resource) ? ($this->resource['types'] ?? []) : $this->types;

        return [
            'year' => $year,
            'types' => VehicleResource::collection($types),
        ];
    }
}
