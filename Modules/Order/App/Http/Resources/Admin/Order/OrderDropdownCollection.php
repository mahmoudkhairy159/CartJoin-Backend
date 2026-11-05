<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Resources\Admin\Order;

use Illuminate\Http\Resources\Json\ResourceCollection;

/** `data.data[]` + `data.pagination{…}` — the standard admin dropdown envelope. */
class OrderDropdownCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'data' => OrderDropdownResource::collection($this->collection),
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
