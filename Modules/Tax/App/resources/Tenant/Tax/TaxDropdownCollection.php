<?php

declare(strict_types=1);

namespace Modules\Tax\App\resources\Tenant\Tax;

use Illuminate\Http\Resources\Json\ResourceCollection;

class TaxDropdownCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'data' => TaxDropdownResource::collection($this->collection),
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
