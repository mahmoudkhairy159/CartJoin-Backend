<?php

declare(strict_types=1);

namespace Modules\Tenant\App\resources\Admin\Tenant;

use Illuminate\Http\Resources\Json\ResourceCollection;

class BaseTenantDropdownCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'data' => BaseTenantDropdownResource::collection($this->collection),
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
