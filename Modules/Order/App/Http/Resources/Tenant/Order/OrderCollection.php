<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Resources\Tenant\Order;

use Illuminate\Http\Resources\Json\ResourceCollection;
use Modules\Order\App\Http\Resources\OrderListResource;

class OrderCollection extends ResourceCollection
{
    public $collects = OrderListResource::class;

    public function toArray($request): array
    {
        return [
            'data' => $this->collection,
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
