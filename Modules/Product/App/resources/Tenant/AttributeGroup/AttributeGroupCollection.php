<?php

declare(strict_types=1);

namespace Modules\Product\App\resources\Tenant\AttributeGroup;

use Illuminate\Http\Resources\Json\ResourceCollection;

class AttributeGroupCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        return [
            'data' => AttributeGroupResource::collection($this->collection),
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
