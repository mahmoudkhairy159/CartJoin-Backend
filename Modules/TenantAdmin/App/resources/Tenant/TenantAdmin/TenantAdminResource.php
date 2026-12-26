<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\resources\Tenant\TenantAdmin;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;
use Modules\Tenant\App\resources\Admin\Tenant\BaseTenantResource;
use Modules\TenantAdmin\App\resources\Tenant\TenantAdminAddress\BaseTenantAdminAddressResource;
use Modules\TenantAdmin\App\resources\Tenant\TenantAdminProfile\BaseTenantAdminProfileResource;
use Modules\TenantAdmin\App\resources\Tenant\TenantRole\BaseTenantRoleResource;

class TenantAdminResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'role_id' => $this->role_id,
            'name' => $this->name,
            'username' => $this->username,
            'email' => $this->email,
            'phone' => $this->phone,
            'birth_date' => $this->birth_date,
            'image_url' => $this->image_url,
            'email_verified_at' => $this->email_verified_at,
            'phone_verified_at' => $this->phone_verified_at,
            'is_active' => $this->is_active,
            'blocked' => $this->blocked,
            'is_owner' => $this->is_owner,
            'branch_access_restricted' => (bool) $this->branch_access_restricted,
            'deleted_by_user_at' => $this->deleted_by_user_at,
            'last_login_at' => $this->last_login_at,
            'last_failed_login_at' => $this->last_failed_login_at,
            'login_attempts' => $this->login_attempts,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'profile' => $this->whenLoaded('profile', function () {
                return new BaseTenantAdminProfileResource($this->profile);
            }),
            'address' => $this->whenLoaded('address', function () {
                return new BaseTenantAdminAddressResource($this->address);
            }),
            'role' => $this->whenLoaded('role', function () {
                $role = $this->resource->assignedRole();

                return $role === null ? null : new BaseTenantRoleResource($role);
            }),
            'tenant' => $this->whenLoaded('tenant', function () {
                return new BaseTenantResource($this->tenant);
            }),
            'created_by' => $this->whenLoaded('createdBy', function () {
                return $this->createdBy ? [
                    'id' => $this->createdBy->id,
                    'name' => $this->createdBy->name,
                    'type' => Str::snake(class_basename($this->createdBy)),
                ] : null;
            }),
            'updated_by' => $this->whenLoaded('updatedBy', function () {
                return $this->updatedBy ? [
                    'id' => $this->updatedBy->id,
                    'name' => $this->updatedBy->name,
                    'type' => Str::snake(class_basename($this->updatedBy)),
                ] : null;
            }),
        ];
    }
}
