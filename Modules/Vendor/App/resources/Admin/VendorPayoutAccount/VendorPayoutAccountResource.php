<?php

declare(strict_types=1);

namespace Modules\Vendor\App\resources\Admin\VendorPayoutAccount;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Single-record resource for an admin payout-account `show` response. Exposes
 * the full `external_account_reference` (lists use the masked collection).
 */
class VendorPayoutAccountResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'vendor_id' => $this->vendor_id,
            'tenant_id' => $this->tenant_id,
            'provider' => $this->provider,
            'external_account_reference' => $this->external_account_reference,
            'is_verified' => $this->is_verified,
            'destination_revision' => $this->destination_revision,
            'verified_at' => $this->verified_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            // Relationships
            'vendor' => $this->whenLoaded('vendor', function () {
                return [
                    'id' => $this->vendor->id,
                    'name' => $this->vendor->name,
                    'slug' => $this->vendor->slug,
                ];
            }),
            'tenant' => $this->whenLoaded('tenant', function () {
                return [
                    'id' => $this->tenant->id,
                    'name' => $this->tenant->name,
                ];
            }),
        ];
    }
}
