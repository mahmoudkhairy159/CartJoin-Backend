<?php

declare(strict_types=1);

namespace Modules\Vendor\App\resources\Admin\VendorPayoutAccount;

use App\Support\MasksSensitiveReference;
use Illuminate\Http\Resources\Json\ResourceCollection;

/**
 * Paginated list collection. Masks `external_account_reference` for every row
 * (settlement references are only shown in full on a single-record `show`).
 */
class VendorPayoutAccountCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'data' => $this->collection->map(fn ($item) => [
                'id' => $item->id,
                'vendor_id' => $item->vendor_id,
                'tenant_id' => $item->tenant_id,
                'provider' => $item->provider,
                'external_account_reference_masked' => MasksSensitiveReference::mask($item->external_account_reference),
                'is_verified' => $item->is_verified,
                'destination_revision' => $item->destination_revision,
                'verified_at' => $item->verified_at,
                'created_at' => $item->created_at,
                'updated_at' => $item->updated_at,
            ]),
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
