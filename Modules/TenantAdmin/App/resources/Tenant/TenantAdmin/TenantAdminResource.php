<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\resources\Tenant\TenantAdmin;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\TenantAdmin\App\resources\Admin\TenantRole\TenantRoleResource;
use Modules\TenantAdmin\App\resources\Tenant\TenantAdminAddress\TenantAdminAddressResource;
use Modules\TenantAdmin\App\resources\Tenant\TenantAdminProfile\TenantAdminProfileResource;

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
            'deleted_by_user_at' => $this->deleted_by_user_at,
            'last_login_at' => $this->last_login_at,
            'last_failed_login_at' => $this->last_failed_login_at,
            'login_attempts' => $this->login_attempts,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'profile' => $this->whenLoaded('profile', function () {
                return new TenantAdminProfileResource($this->profile);
            }),
            'address' => $this->whenLoaded('address', function () {
                return new TenantAdminAddressResource($this->address);
            }),
            'role' => $this->whenLoaded('role', function () {
                return new TenantRoleResource($this->role);
            }),

        ];
    }
}
