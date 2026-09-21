<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Resources\Vendor\Review;

use Illuminate\Http\Resources\Json\ResourceCollection;

/**
 * Identical `data` + `pagination` envelope to the storefront collection — the
 * only difference is that rows go through the Vendor ProductQuestionResource.
 */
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
