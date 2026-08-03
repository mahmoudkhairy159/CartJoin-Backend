<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Resources\Tenant\PaymentGateway;

use Illuminate\Http\Resources\Json\ResourceCollection;

class PaymentGatewayCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        return [
            'data' => PaymentGatewayResource::collection($this->collection),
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
