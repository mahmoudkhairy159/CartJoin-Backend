<?php

declare(strict_types=1);

namespace Modules\Admin\App\resources\Role;

use Illuminate\Http\Resources\Json\ResourceCollection;

class RoleDropdownCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        return [
            'data' => RoleDropdownResource::collection($this->collection),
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
