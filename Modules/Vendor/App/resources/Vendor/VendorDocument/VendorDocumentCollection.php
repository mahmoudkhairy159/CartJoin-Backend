<?php

declare(strict_types=1);

namespace Modules\Vendor\App\resources\Vendor\VendorDocument;

use Illuminate\Http\Resources\Json\ResourceCollection;

class VendorDocumentCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'data' => VendorDocumentResource::collection($this->collection),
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
