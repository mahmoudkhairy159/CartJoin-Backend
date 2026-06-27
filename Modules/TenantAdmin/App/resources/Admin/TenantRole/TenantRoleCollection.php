<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\resources\Admin\TenantRole;

use Illuminate\Http\Resources\Json\ResourceCollection;
use Modules\TenantAdmin\App\resources\Admin\TenantRole\BaseTenantRole\BaseTenantRoleResource;

class TenantRoleCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        return [
            'data' => BaseTenantRoleResource::collection($this->collection),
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
