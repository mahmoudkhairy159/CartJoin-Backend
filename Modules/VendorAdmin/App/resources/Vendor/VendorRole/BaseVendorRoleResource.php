<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\resources\Vendor\VendorRole;

use Illuminate\Http\Resources\Json\JsonResource;

class BaseVendorRoleResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'permission_type' => $this->permission_type,
            'admins_count' => $this->when(isset($this->vendor_admins_count), $this->vendor_admins_count),
        ];
    }
}
