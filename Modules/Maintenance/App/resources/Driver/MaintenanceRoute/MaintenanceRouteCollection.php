<?php

namespace Modules\Maintenance\App\resources\Driver\MaintenanceRoute;

use Illuminate\Http\Resources\Json\ResourceCollection;

class MaintenanceRouteCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        return [
            'data' => MaintenanceRouteResource::collection($this->collection),
            'pagination' => [
                'total' => $this->total(),
                'per_page' => $this->perPage(),
                'current_page' => $this->currentPage(),
                'last_page' => $this->lastPage(),
                'from' => $this->firstItem(),
                'to' => $this->lastItem(),
                'has_more_pages' => $this->hasMorePages(),
            ],
        ];
    }
}
