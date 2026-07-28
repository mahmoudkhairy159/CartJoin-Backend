<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\resources\Admin\TenantAdmin;

use Illuminate\Http\Resources\Json\ResourceCollection;

class TenantAdminDropdownCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'data' => TenantAdminDropdownResource::collection($this->collection),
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
