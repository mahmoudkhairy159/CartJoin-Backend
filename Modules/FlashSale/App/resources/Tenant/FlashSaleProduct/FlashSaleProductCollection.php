<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\resources\Tenant\FlashSaleProduct;

use Illuminate\Http\Resources\Json\ResourceCollection;

class FlashSaleProductCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        return [
            'data' => FlashSaleProductResource::collection($this->collection),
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
