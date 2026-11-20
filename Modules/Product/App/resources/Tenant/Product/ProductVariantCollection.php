<?php

declare(strict_types=1);

namespace Modules\Product\App\resources\Tenant\Product;

use App\Support\ApiPagination;
use Illuminate\Http\Resources\Json\ResourceCollection;

class ProductVariantCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        return [
            'data' => ProductVariantResource::collection($this->collection),
            'pagination' => ApiPagination::metadata($this->resource),
        ];
    }
}
