<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Resources\Tenant\Review;

use Illuminate\Http\Resources\Json\ResourceCollection;

class ProductQuestionCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        return [
            'data' => ProductQuestionResource::collection($this->collection),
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
