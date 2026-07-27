<?php

declare(strict_types=1);

namespace Modules\Admin\App\resources\Admin;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Admin\App\resources\Role\BaseRoleResource;

class AdminResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'username' => $this->username,
            'phone' => $this->phone,
            'birth_date' => $this->birth_date,
            'name' => $this->name,
            'is_active' => $this->is_active,
            'blocked' => $this->blocked,
            'login_attempts' => $this->login_attempts,
            'last_failed_login_at' => $this->last_failed_login_at,
            'last_login_at' => $this->last_login_at,
            'image_url' => $this->image_url,
            'created_at' => $this->created_at?->toISO8601String(),
            'updated_at' => $this->updated_at?->toISO8601String(),
            'role' => new BaseRoleResource($this->role),
            'permissions' => $this->permissions(),
            'created_by' => $this->whenLoaded('createdBy', function () {
                return $this->createdBy ? [
                    'id' => $this->createdBy->id,
                    'name' => $this->createdBy->name,
                    'email' => $this->createdBy->email,
                    'image_url' => $this->createdBy->image_url,
                ] : null;
            }),
            'updated_by' => $this->whenLoaded('updatedBy', function () {
                return $this->updatedBy ? [
                    'id' => $this->updatedBy->id,
                    'name' => $this->updatedBy->name,
                    'email' => $this->updatedBy->email,
                    'image_url' => $this->updatedBy->image_url,
                ] : null;
            }),
        ];
    }
}
