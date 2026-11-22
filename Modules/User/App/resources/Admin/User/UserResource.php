<?php

declare(strict_types=1);

namespace Modules\User\App\resources\Admin\User;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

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
            'setup_required' => (bool) $this->must_change_password,
            'tenant_id' => $this->tenant_id,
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
            'created_by' => $this->whenLoaded('createdBy', function () {
                return $this->createdBy ? [
                    // snake_cased basename, never the PHP FQCN — matches the
                    // client's shared actor-label resolver and the other
                    // modules' polymorphic-actor shape.
                    'type' => Str::snake(class_basename($this->createdBy)),
                    'id' => $this->createdBy->id,
                    'name' => $this->createdBy->name,
                    'email' => $this->createdBy->email,
                    'image_url' => $this->createdBy->image_url,
                ] : null;
            }),
            'updated_by' => $this->whenLoaded('updatedBy', function () {
                return $this->updatedBy ? [
                    'type' => Str::snake(class_basename($this->updatedBy)),
                    'id' => $this->updatedBy->id,
                    'name' => $this->updatedBy->name,
                    'email' => $this->updatedBy->email,
                    'image_url' => $this->updatedBy->image_url,
                ] : null;
            }),
            'tenant' => $this->whenLoaded('tenant', function () {
                return $this->tenant ? [
                    'id' => $this->tenant->id,
                    'name' => $this->tenant->name,
                    'email' => $this->tenant->email,
                    'image_url' => $this->tenant->image_url,
                ] : null;
            }),
        ];
    }
}
