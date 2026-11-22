<?php

declare(strict_types=1);

namespace Modules\Tenant\App\resources\Admin\Tenant;

use Illuminate\Http\Resources\Json\JsonResource;

class BaseTenantResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'type' => $this->type,
            'is_active' => $this->is_active,
            'lifecycle_state' => $this->resource->lifecycleState(),
            'lifecycle_version' => (int) ($this->lifecycle_version ?? 1),
            'launch_required' => (bool) $this->launch_required,
            'launched_at' => $this->launched_at?->toIso8601String(),
            'email' => $this->email,
            'phone' => $this->phone,
            'image_url' => $this->image_url,
            'name' => $this->name,
            'slug' => $this->slug,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'users_count' => $this->when(isset($this->users_count), $this->users_count),
        ];
    }
}
