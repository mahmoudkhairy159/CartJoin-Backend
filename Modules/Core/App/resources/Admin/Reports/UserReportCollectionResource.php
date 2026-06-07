<?php

namespace Modules\Core\App\resources\Admin\Reports;

use Illuminate\Http\Resources\Json\ResourceCollection;

class UserReportCollectionResource extends ResourceCollection
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'data' => UserReportResource::collection($this->collection),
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
