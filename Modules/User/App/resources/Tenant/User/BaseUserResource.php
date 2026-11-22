<?php

declare(strict_types=1);

namespace Modules\User\App\resources\Tenant\User;

use Illuminate\Http\Resources\Json\JsonResource;

class BaseUserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        $relationship = $this->resource->currentStoreRelationship();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'phone' => $this->phone,
            'email' => $this->email,
            'is_active' => $relationship?->is_active,
            'blocked' => $relationship?->blocked,
            'setup_required' => $relationship && (int) $this->tenant_id === $relationship->tenant_id && (bool) $this->must_change_password,
            'tenant_id' => null,
            'relationship_tenant_id' => $relationship?->tenant_id,

            'deleted_by_user_at' => $this->deleted_by_user_at,
            'login_attempts' => null,
            'last_failed_login_at' => null,
            'verified_at' => $this->verified_at,
            'image_url' => $this->image_url,
            'preferable_language' => $this->preferable_language,
            'dark_mode' => null,
            'registered_from' => null,
            'created_at' => $relationship?->created_at?->toISO8601String(),

            'updated_at' => $relationship?->updated_at?->toISO8601String(),
            'last_login_at' => null,
            'tenant' => null,
        ];
    }
}
