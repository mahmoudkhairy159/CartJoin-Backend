<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Resources\Admin\OrderItem;

use Illuminate\Http\Resources\Json\ResourceCollection;

/** `data.data[]` + `data.pagination{…}` — the standard admin dropdown envelope. */
class OrderItemDropdownCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'data' => OrderItemDropdownResource::collection($this->collection),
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
