<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Resources\Tenant\CommissionAdjustment;

use Illuminate\Http\Resources\Json\ResourceCollection;

class CommissionAdjustmentCollection extends ResourceCollection
{
    public $collects = CommissionAdjustmentResource::class;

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
