<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\resources\Vendor\VendorAdmin;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\VendorAdmin\App\resources\Vendor\VendorAdminAddress\VendorAdminAddressResource;
use Modules\VendorAdmin\App\resources\Vendor\VendorAdminProfile\VendorAdminProfileResource;
use Modules\VendorAdmin\App\resources\Vendor\VendorRole\BaseVendorRoleResource;
use Modules\VendorAdmin\App\resources\Vendor\VendorRole\VendorRoleResource;

/**
 * Self-service resource used by the vendor portal (vendor-api guard) to
 * represent staff members of the acting vendor's organization.
 */
class VendorAdminResource extends JsonResource
{
    public function __construct($resource, private readonly bool $includeRolePermissions = false)
    {
        parent::__construct($resource);
    }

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

            'role' => $this->whenLoaded('role', function () {
                $role = $this->resource->assignedRole();
                if ($role === null) {
                    return null;
                }

                return $this->includeRolePermissions
                    ? new VendorRoleResource($role)
                    : new BaseVendorRoleResource($role);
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
