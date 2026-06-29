<?php

declare(strict_types=1);

namespace Modules\Vendor\App\resources\Tenant\VendorPayoutAccount;

use Illuminate\Http\Resources\Json\ResourceCollection;

/**
 * Tenant-side (tenant-api guard) read-only paginated collection. The
 * settlement reference is always masked (single Resource mirrors this).
 */
class VendorPayoutAccountCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'data' => VendorPayoutAccountResource::collection($this->collection),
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
