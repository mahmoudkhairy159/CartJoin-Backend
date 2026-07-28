<?php

declare(strict_types=1);

namespace Modules\User\App\resources\Admin\User;

use Illuminate\Http\Resources\Json\ResourceCollection;

class UserCollection extends ResourceCollection
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        $per_page = $this->perPage();

        return [
            'data' => BaseUserResource::collection($this->collection),
            'pagination' => [
                'total' => $this->total(),
                'per_page' => $per_page,
                'current_page' => $this->currentPage(),
                'last_page' => $this->lastPage(),
                'from' => $this->firstItem(),
                'to' => $this->lastItem(),
            ],
        ];
    }
}
