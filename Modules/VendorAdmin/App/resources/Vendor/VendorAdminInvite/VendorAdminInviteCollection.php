<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\resources\Vendor\VendorAdminInvite;

use Illuminate\Http\Resources\Json\ResourceCollection;

class VendorAdminInviteCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'data' => VendorAdminInviteResource::collection($this->collection),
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
