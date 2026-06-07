<?php

namespace Modules\Core\App\resources\Tenant\Color;

use Illuminate\Http\Resources\Json\ResourceCollection;

class ColorCollection extends ResourceCollection
{
    /**
     * Transform the resource collection into an array.
     *
     * @return array<int|string, mixed>
     */
    public function toArray($request): array
    {
        return [
            'data'          => ColorResource::collection($this->collection),
            'pagination'    => [
                    'total'         => $this->total(),
                    'per_page'      => $this->perPage(),
                    'current_page'  => $this->currentPage(),
                    'last_page'     => $this->lastPage(),
                    'from'          => $this->firstItem(),
                    'to'            => $this->lastItem(),
            ],
        ];
    }
}