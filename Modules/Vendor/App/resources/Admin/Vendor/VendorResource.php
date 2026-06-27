<?php

declare(strict_types=1);

namespace Modules\Vendor\App\resources\Admin\Vendor;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Vendor\App\resources\Admin\TenantVendor\TenantVendorResource;
use Modules\Vendor\App\resources\Admin\VendorAddress\VendorAddressResource;

class VendorResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'email' => $this->email,
            'phone' => $this->phone,
            'logo_url' => $this->logo_url,
            'website' => $this->website,
            'is_active' => $this->is_active,
            'description' => $this->description,
            'translations' => $this->translations,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            // Relationships
            'tenant_vendors' => $this->whenLoaded('tenantVendors', function () {
                return TenantVendorResource::collection($this->tenantVendors);
            }),
            'addresses' => $this->whenLoaded('addresses', function () {
                return VendorAddressResource::collection($this->addresses);
            }),
        ];
    }
}
