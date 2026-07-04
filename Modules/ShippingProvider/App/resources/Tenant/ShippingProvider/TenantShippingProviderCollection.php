<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\resources\Tenant\ShippingProvider;

use Illuminate\Http\Resources\Json\ResourceCollection;

class TenantShippingProviderCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        return [
            'data' => TenantShippingProviderResource::collection($this->collection),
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
