<?php

declare(strict_types=1);

namespace Modules\Area\App\resources\Admin\Country;

use Illuminate\Http\Resources\Json\ResourceCollection;

class CountryDropdownCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'data' => CountryDropdownResource::collection($this->collection),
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
