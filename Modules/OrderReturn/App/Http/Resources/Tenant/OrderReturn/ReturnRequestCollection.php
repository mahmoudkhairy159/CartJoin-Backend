<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Resources\Tenant\OrderReturn;

use Illuminate\Http\Resources\Json\ResourceCollection;

class ReturnRequestCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        return [
            'data' => ReturnRequestResource::collection($this->collection),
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
