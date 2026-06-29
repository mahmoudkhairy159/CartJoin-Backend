<?php

declare(strict_types=1);

namespace Modules\Currency\App\resources\Admin\Currency;

use Illuminate\Http\Resources\Json\ResourceCollection;

class CurrencyDropdownCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'data' => CurrencyDropdownResource::collection($this->collection),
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
