<?php

declare(strict_types=1);

namespace Modules\Faqs\App\resources\Tenant\FaqCategory;

use Illuminate\Http\Resources\Json\ResourceCollection;

class FaqCategoryCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'data' => ShortFaqCategoryResource::collection($this->collection),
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
