<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\resources\Admin\VendorAdmin;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\VendorAdmin\App\resources\Admin\VendorAdminAddress\VendorAdminAddressResource;
use Modules\VendorAdmin\App\resources\Admin\VendorAdminProfile\VendorAdminProfileResource;
use Modules\VendorAdmin\App\resources\Admin\VendorRole\BaseVendorRoleResource;

class VendorAdminResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'vendor_id' => $this->vendor_id,
            'role_id' => $this->resource->relationLoaded('role') ? $this->resource->assignedRole()?->id : $this->role_id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'is_active' => $this->is_active,
            'is_owner' => $this->is_owner,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            // Relationships
            'role' => $this->whenLoaded('role', function () {
                $role = $this->resource->assignedRole();

                return $role === null ? null : new BaseVendorRoleResource($role);
            }),
            'vendor' => $this->whenLoaded('vendor', function () {
                return [
                    'id' => $this->vendor->id,
                    'name' => $this->vendor->name,
                    'slug' => $this->vendor->slug,
                    'logo_url' => $this->vendor->logo_url,
                ];
            }),
            'profile' => $this->whenLoaded('profile', function () {
                return new VendorAdminProfileResource($this->profile);
            }),
            'address' => $this->whenLoaded('address', function () {
                return new VendorAdminAddressResource($this->address);
            }),
        ];
    }
}
