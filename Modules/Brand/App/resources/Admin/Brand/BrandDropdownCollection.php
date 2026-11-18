<?php

declare(strict_types=1);

namespace Modules\Brand\App\resources\Admin\Brand;

use Illuminate\Http\Resources\Json\ResourceCollection;

class BrandDropdownCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'data' => BrandDropdownResource::collection($this->collection),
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
