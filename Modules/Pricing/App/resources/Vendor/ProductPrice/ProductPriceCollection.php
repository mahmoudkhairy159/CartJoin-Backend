<?php

declare(strict_types=1);

namespace Modules\Pricing\App\resources\Vendor\ProductPrice;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Resources\Json\ResourceCollection;
use JsonSerializable;

class ProductPriceCollection extends ResourceCollection
{
    public function toArray($request): array|Arrayable|JsonSerializable
    {
        return [
            'data' => ProductPriceResource::collection($this->collection),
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
