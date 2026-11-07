<?php

declare(strict_types=1);

namespace Modules\Vendor\App\resources\Tenant\VendorPayoutAccount;

use App\Support\MasksSensitiveReference;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Tenant-side (tenant-api guard) read-only payout-account resource.
 *
 * The tenant never sees the full settlement reference — it is always masked
 * here (single `show` included), since the tenant is a marketplace host, not
 * the account owner.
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
            'external_account_reference_masked' => MasksSensitiveReference::mask($this->external_account_reference),
            'is_verified' => $this->is_verified,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            'vendor' => $this->whenLoaded('vendor', function () {
                return [
                    'id' => $this->vendor->id,
                    'name' => $this->vendor->name,
                    'slug' => $this->vendor->slug,
                    'tenant_vendor_id' => $this->when(
                        $this->vendor->relationLoaded('tenantVendors'),
                        fn () => $this->vendor->tenantVendors->first()?->id,
                    ),
                ];
            }),
        ];
    }
}
