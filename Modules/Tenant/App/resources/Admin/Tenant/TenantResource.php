<?php

declare(strict_types=1);

namespace Modules\Tenant\App\resources\Admin\Tenant;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Core\App\resources\Admin\WorkingHour\WorkingHourResource;
use Modules\Tenant\App\resources\Admin\TenantOwner\TenantOwnerResource;
use Modules\Tenant\App\resources\Admin\TenantAdmin\TenantAdminResource;

class TenantResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id'                => $this->id,
            'code'              => $this->code,
            'type'              => $this->type,
            'status'            => $this->status,
            'email'             => $this->email,
            'phone'             => $this->phone,
            'image_url'             => $this->image_url,
            'name'              => $this->name,
            'slug'              => $this->slug,
            'created_at'        => $this->created_at,
            'updated_at'        => $this->updated_at,
            'users_count'       => $this->users_count,

            // Translations
            'translations' => $this->translations,



            'working_hours'     => $this->whenLoaded('workingHours', function () {
                return WorkingHourResource::collection($this->workingHours);
            }),
            'working_days'      => $this->whenLoaded('workingDays', function () {
                return WorkingHourResource::collection($this->workingDays);
            }),
            'day_off'           => $this->whenLoaded('dayOff', function () {
                return WorkingHourResource::collection($this->dayOff);
            }),
            'owners'            => $this->whenLoaded('owners', function () {
                return TenantOwnerResource::collection($this->owners);
            }),
            'tenant_admins'     => $this->whenLoaded('tenantAdmins', function () {
                return TenantAdminResource::collection($this->tenantAdmins);
            }),


            // Audit fields
            'created_by'        => $this->whenLoaded('createdBy', function() {
                return $this->createdBy ? [
                    'id'   => $this->createdBy->id,
                    'name' => $this->createdBy->name,
                    'type' => \Illuminate\Support\Str::snake(class_basename($this->createdBy)),
                    'image_url' => $this->createdBy?->image_url,
                ] : null;
            }),
            'updated_by'        => $this->whenLoaded('updatedBy', function() {
                return $this->updatedBy ? [
                    'id'   => $this->updatedBy->id,
                    'name' => $this->updatedBy->name,
                    'type' => \Illuminate\Support\Str::snake(class_basename($this->updatedBy)),
                    'image_url' => $this->updatedBy?->image_url,
                ] : null;
            }),
        ];
    }
}
