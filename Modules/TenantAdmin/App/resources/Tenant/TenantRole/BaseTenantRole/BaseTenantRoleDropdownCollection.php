<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\resources\Tenant\TenantRole\BaseTenantRole;

use Illuminate\Http\Resources\Json\ResourceCollection;

class BaseTenantRoleDropdownCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        return [
            'data' => BaseTenantRoleDropdownResource::collection($this->collection),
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
