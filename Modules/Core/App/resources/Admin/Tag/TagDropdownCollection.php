<?php

declare(strict_types=1);

namespace Modules\Core\App\resources\Admin\Tag;

use Illuminate\Http\Resources\Json\ResourceCollection;

class TagDropdownCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'data' => TagDropdownResource::collection($this->collection),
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
