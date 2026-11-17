<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\resources\Admin\VendorAdmin;

use Illuminate\Http\Resources\Json\JsonResource;

class BaseVendorAdminResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'vendor_id' => $this->vendor_id,
            'role_id' => $this->role_id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'is_active' => $this->is_active,
            'is_owner' => $this->is_owner,
        ];
    }
}
