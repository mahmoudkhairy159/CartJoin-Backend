<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\resources\Admin\TenantAdmin;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Tenant\App\resources\Admin\Tenant\BaseTenantResource;
use Modules\TenantAdmin\App\resources\Admin\TenantRole\BaseTenantRoleResource;

/**
 * Lean list / nested representation — no profile, address, audit actors,
 * or verification timestamps. Detail endpoints use {@see TenantAdminResource}.
 */
class BaseTenantAdminResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'role_id' => $this->role_id,
            'name' => $this->name,
            'email' => $this->email,
            'image_url' => $this->image_url,
            'is_active' => $this->is_active,
            'blocked' => $this->blocked,
            'is_owner' => $this->is_owner,
            'branch_access_restricted' => (bool) $this->branch_access_restricted,
            'deleted_by_user_at' => $this->deleted_by_user_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'role' => $this->whenLoaded('role', function () {
                $role = $this->resource->assignedRole();

                return $role === null ? null : new BaseTenantRoleResource($role);
            }),
            'tenant' => $this->whenLoaded('tenant', function () {
                return new BaseTenantResource($this->tenant);
            }),
        ];
    }
}
