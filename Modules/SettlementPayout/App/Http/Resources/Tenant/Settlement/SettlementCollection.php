<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Resources\Tenant\Settlement;

use Illuminate\Http\Resources\Json\ResourceCollection;

class SettlementCollection extends ResourceCollection
{
    public $collects = SettlementResource::class;

    public function toArray($request): array
    {
        return [
            'data' => $this->collection,
            'meta' => [
                'current_page' => $this->currentPage(),
                'last_page' => $this->lastPage(),
                'per_page' => $this->perPage(),
                'total' => $this->total(),
            ],
        ];
    }
}
