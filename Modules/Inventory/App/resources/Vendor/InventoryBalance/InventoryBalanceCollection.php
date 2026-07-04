<?php

declare(strict_types=1);

namespace Modules\Inventory\App\resources\Vendor\InventoryBalance;

use Illuminate\Http\Resources\Json\ResourceCollection;

class InventoryBalanceCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        return [
            'data'       => InventoryBalanceResource::collection($this->collection),
            'pagination' => [
                'total'        => $this->resource->total(),
                'count'        => $this->resource->count(),
                'per_page'     => $this->resource->perPage(),
                'current_page' => $this->resource->currentPage(),
                'total_pages'  => $this->resource->lastPage(),
            ],
        ];
    }
}
