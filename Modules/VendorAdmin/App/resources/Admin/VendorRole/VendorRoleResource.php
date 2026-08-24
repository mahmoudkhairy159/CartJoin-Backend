<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\resources\Admin\VendorRole;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Vendor\App\resources\Admin\Vendor\BaseVendorResource;

class VendorRoleResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'vendor_id' => $this->vendor_id,
            'name' => $this->name,
            'description' => $this->description,
            'permission_type' => $this->permission_type,
            'permissions' => $this->permissions,
            'admins_count' => $this->when(isset($this->vendor_admins_count), $this->vendor_admins_count),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'vendor' => $this->whenLoaded('vendor', function () {
                return new BaseVendorResource($this->vendor);
            }),
            'translations' => $this->whenLoaded('translations', function () {
                return $this->translations;
            }),
        ];
    }
}
