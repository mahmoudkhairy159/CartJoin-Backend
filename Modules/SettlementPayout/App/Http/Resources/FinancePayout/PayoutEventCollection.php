<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Resources\FinancePayout;

use Illuminate\Http\Resources\Json\ResourceCollection;

final class PayoutEventCollection extends ResourceCollection
{
    public $collects = PayoutEventResource::class;

    public function toArray($request): array
    {
        return ['data' => $this->collection, 'pagination' => [
            'total' => $this->total(), 'per_page' => $this->perPage(), 'current_page' => $this->currentPage(),
            'last_page' => $this->lastPage(), 'from' => $this->firstItem(), 'to' => $this->lastItem(),
        ]];
    }
}
