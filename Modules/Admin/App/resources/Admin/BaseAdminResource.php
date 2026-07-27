<?php

declare(strict_types=1);

namespace Modules\Admin\App\resources\Admin;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Admin\App\resources\Role\BaseRoleResource;

class BaseAdminResource extends JsonResource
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
            'name' => $this->name,
            'is_active' => $this->is_active,
            'blocked' => $this->blocked,
            'image_url' => $this->image_url,
            'created_at' => $this->created_at?->toISO8601String(),
            'updated_at' => $this->updated_at?->toISO8601String(),
            'role' => new BaseRoleResource($this->role),
        ];
    }
}
