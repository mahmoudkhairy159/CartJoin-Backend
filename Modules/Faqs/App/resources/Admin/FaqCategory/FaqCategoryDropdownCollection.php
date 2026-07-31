<?php

declare(strict_types=1);

namespace Modules\Faqs\App\resources\Admin\FaqCategory;

use Illuminate\Http\Resources\Json\ResourceCollection;

class FaqCategoryDropdownCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'data' => FaqCategoryDropdownResource::collection($this->collection),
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
