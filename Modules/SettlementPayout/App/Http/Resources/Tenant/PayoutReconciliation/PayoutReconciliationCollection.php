<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Resources\Tenant\PayoutReconciliation;

use Illuminate\Http\Resources\Json\ResourceCollection;

final class PayoutReconciliationCollection extends ResourceCollection
{
    public $collects = PayoutReconciliationEntryResource::class;

    public function toArray($request): array
    {
        return [
            'data' => $this->collection,
            'pagination' => [
                'total' => $this->total(), 'per_page' => $this->perPage(), 'current_page' => $this->currentPage(),
                'last_page' => $this->lastPage(), 'from' => $this->firstItem(), 'to' => $this->lastItem(),
            ],
        ];
    }
}
