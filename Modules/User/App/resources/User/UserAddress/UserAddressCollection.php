<?php

declare(strict_types=1);

namespace Modules\User\App\resources\User\UserAddress;

use Illuminate\Http\Resources\Json\ResourceCollection;

class UserAddressCollection extends ResourceCollection
{
    public $collects = UserAddressResource::class;

    /**
     * Transform the resource collection into an array.
     */
    public function toArray($request): array
    {
        return [
            'data' => $this->collection,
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
