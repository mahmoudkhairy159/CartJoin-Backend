<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\resources\Tenant\TenantRole;

use Illuminate\Http\Resources\Json\JsonResource;

class BaseTenantRoleResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'permission_type' => $this->permission_type,
            'admins_count' => $this->when(isset($this->tenant_admins_count), $this->tenant_admins_count),
        ];
    }
}
