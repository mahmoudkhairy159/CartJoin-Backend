<?php

namespace Modules\Maintenance\App\resources\Driver\ServiceRoute;

use Illuminate\Http\Resources\Json\ResourceCollection;

class ServiceRouteCollection extends ResourceCollection
{
    public function toArray($request): array
    {


        return [
            'data' => ServiceRouteResource::collection($this->collection),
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



