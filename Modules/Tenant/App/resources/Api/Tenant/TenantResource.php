<?php

declare(strict_types=1);

namespace Modules\Tenant\App\resources\Api\Tenant;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Core\App\resources\Api\WorkingHour\WorkingHourResource;
use Modules\Tenant\App\resources\Api\TenantOwner\TenantOwnerResource;
use Modules\Tenant\App\resources\Api\TenantAdmin\TenantAdminResource;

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



        ];
    }
}
