<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Resources\Admin\Commission;

use Illuminate\Http\Resources\Json\ResourceCollection;

/**
 * `data.data[]` + `data.pagination{…}` — the shape every other admin
 * `list-dropdown` answers with (see `CurrencyDropdownCollection`), not the
 * `meta` block the commission *ledger* collection uses.
 */
class OrderItemCommissionDropdownCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'data' => OrderItemCommissionDropdownResource::collection($this->collection),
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
