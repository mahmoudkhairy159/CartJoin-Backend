<?php

declare(strict_types=1);

namespace Modules\User\App\resources\Tenant\User;

use Illuminate\Http\Resources\Json\ResourceCollection;

class UserDropdownCollection extends ResourceCollection
{
    public function toArray($request): array
    {
        return [
            'data' => UserDropdownResource::collection($this->collection),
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
