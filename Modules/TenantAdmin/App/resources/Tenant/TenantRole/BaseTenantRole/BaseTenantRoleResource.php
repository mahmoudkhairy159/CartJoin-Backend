<?php

namespace Modules\TenantAdmin\App\resources\Tenant\TenantRole\BaseTenantRole;

use Illuminate\Http\Resources\Json\JsonResource;

class BaseTenantRoleResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id'            => $this->id,
            'name'          => $this->name,
            'description'    => $this->description,
            'permission_type'    => $this->permission_type,
            'permissions' => $this->permissions,
            'admins_count' => $this->tenant_admins_count,
        ];
    }
}
