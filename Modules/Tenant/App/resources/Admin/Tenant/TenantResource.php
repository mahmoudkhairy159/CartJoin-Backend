<?php

declare(strict_types=1);

namespace Modules\Tenant\App\resources\Admin\Tenant;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;
use Modules\Core\App\resources\Admin\WorkingHour\WorkingHourResource;
use Modules\Tenant\App\Support\TenantSupportAvailability;
use Modules\TenantAdmin\App\resources\Admin\TenantAdmin\BaseTenantAdminResource;

class TenantResource extends JsonResource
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
            'users_count' => $this->users_count,
            'support_sessions_enabled' => TenantSupportAvailability::enabled()
                && (bool) $request->user('admin-api')?->hasPermission('tenants.support-access'),

            // Translations
            'translations' => $this->translations,

            'working_hours' => $this->whenLoaded('workingHours', function () {
                return WorkingHourResource::collection($this->workingHours);
            }),
            'working_days' => $this->whenLoaded('workingDays', function () {
                return WorkingHourResource::collection($this->workingDays);
            }),
            'day_off' => $this->whenLoaded('dayOff', function () {
                return WorkingHourResource::collection($this->dayOff);
            }),
            'owners' => $this->whenLoaded('owners', function () {
                return BaseTenantAdminResource::collection($this->owners);
            }),
            'tenant_admins' => $this->whenLoaded('tenantAdmins', function () {
                return BaseTenantAdminResource::collection($this->tenantAdmins);
            }),

            // Audit fields
            'created_by' => $this->whenLoaded('createdBy', function () {
                return $this->createdBy ? [
                    'id' => $this->createdBy->id,
                    'name' => $this->createdBy->name,
                    'type' => Str::snake(class_basename($this->createdBy)),
                    'image_url' => $this->createdBy?->image_url,
                ] : null;
            }),
            'updated_by' => $this->whenLoaded('updatedBy', function () {
                return $this->updatedBy ? [
                    'id' => $this->updatedBy->id,
                    'name' => $this->updatedBy->name,
                    'type' => Str::snake(class_basename($this->updatedBy)),
                    'image_url' => $this->updatedBy?->image_url,
                ] : null;
            }),
        ];
    }
}
