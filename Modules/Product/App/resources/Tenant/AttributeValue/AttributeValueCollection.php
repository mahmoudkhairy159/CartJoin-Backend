<?php

declare(strict_types=1);

namespace Modules\Product\App\resources\Tenant\AttributeValue;

use Illuminate\Http\Resources\Json\ResourceCollection;

class AttributeValueCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        return [
            'data' => AttributeValueResource::collection($this->collection),
        ];
    }
}
