<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Resources\Admin\Settlement;

use Illuminate\Http\Resources\Json\ResourceCollection;

class SettlementLineCollection extends ResourceCollection
{
    public $collects = SettlementLineResource::class;

    public function toArray($request): array
    {
        return [
            'data' => $this->collection,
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
