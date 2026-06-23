<?php

namespace Modules\User\App\resources\Admin\User;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Admin\App\resources\Admin\AdminResource;
use Modules\Tenant\App\resources\Admin\Tenant\BaseTenant\BaseTenantResource;

class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'phone' => $this->phone,
            'email' => $this->email,
            'is_active' => $this->is_active,
            'blocked' => $this->blocked,
            'deleted_by_user_at' => $this->deleted_by_user_at,
            'login_attempts' => $this->login_attempts,
            'last_failed_login_at' => $this->last_failed_login_at,
            'verified_at' => $this->verified_at,
            'image_url' => $this->image_url,
            'preferable_language' => $this->preferable_language,
            'dark_mode' => $this->dark_mode,
            'registered_from' => $this->registered_from,
            'created_at' => $this->created_at?->toISO8601String(),

            'updated_at' => $this->updated_at?->toISO8601String(),
            'last_login_at' => $this->last_login_at,
            'type' => $this->type,
            'address' => $this->address,
            'address_latitude' => $this->address_latitude,
            'address_longitude' => $this->address_longitude,
            'created_by' => new AdminResource($this->whenLoaded('createdBy')),
            'updated_by' => new AdminResource($this->whenLoaded('updatedBy')),
            'tenant_id' => $this->tenant_id,
            'tenant' => new BaseTenantResource($this->whenLoaded('tenant')),
        ];
    }
}
