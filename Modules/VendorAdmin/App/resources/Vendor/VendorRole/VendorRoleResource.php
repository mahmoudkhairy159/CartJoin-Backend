<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\resources\Vendor\VendorRole;

use Illuminate\Http\Resources\Json\JsonResource;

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
            'translations' => $this->whenLoaded('translations', function () {
                return $this->translations;
            }),
        ];
    }
}
