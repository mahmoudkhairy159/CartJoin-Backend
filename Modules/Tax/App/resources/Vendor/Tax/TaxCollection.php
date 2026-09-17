<?php

declare(strict_types=1);

namespace Modules\Tax\App\resources\Vendor\Tax;

use Illuminate\Http\Resources\Json\ResourceCollection;

class TaxCollection extends ResourceCollection
{
    public $collects = TaxResource::class;

    /**
     * `$data` is a `LengthAwarePaginator` (see `BaseService::getAll()`), but a
     * bare `ResourceCollection` never surfaces its pagination metadata unless
     * `toArray()` explicitly asks for it — see the sibling
     * `Modules\Product\App\resources\Tenant\Product\ProductCollection` for the
     * same pattern every other paginated vendor collection in this codebase
     * follows.
     */
    public function toArray($request): array
    {
        return [
            'data' => TaxResource::collection($this->collection),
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
