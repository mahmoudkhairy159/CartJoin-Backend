<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Resources\Admin\Payment;

use Illuminate\Http\Resources\Json\ResourceCollection;

class PaymentCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        return [
            'data' => PaymentResource::collection($this->collection),
            // Same pagination shape as OrderCollection: the platform-admin FE
            // envelope guard requires total/per_page/current_page/last_page/
            // from/to; the legacy count/total_pages keys are dropped.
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
