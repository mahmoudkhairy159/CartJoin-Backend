<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\resources\Admin\TenantRole;

use Illuminate\Http\Resources\Json\JsonResource;

class TenantRoleResource extends JsonResource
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
            'permissions' => $this->permissions,
            'admins_count' => $this->tenant_admins_count,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            'translations' => $this->whenLoaded('translations', function () {
                return $this->translations;
            }),
        ];
    }
}
