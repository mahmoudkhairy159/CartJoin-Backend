<?php

declare(strict_types=1);

namespace Modules\Vendor\App\resources\Vendor\VendorAddress;

use Illuminate\Http\Resources\Json\ResourceCollection;

class VendorAddressCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'data' => VendorAddressResource::collection($this->collection),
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
