<?php

namespace Modules\User\App\resources\Driver\User;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Tenant\App\resources\Driver\Tenant\TenantResource;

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
            'status' => $this->status,
            'blocked' => $this->blocked,
            'deleted_by_user_at' => $this->deleted_by_user_at,
            'login_attempts' => $this->login_attempts,
            'last_failed_login_at' => $this->last_failed_login_at,
            'verified_at' => $this->verified_at,
            'allowed_to_send_special_trip_requests' => $this->allowed_to_send_special_trip_requests,
            'allowed_to_send_dynamic_trip_requests' => $this->allowed_to_send_dynamic_trip_requests,
            'allow_special' => $this->allow_special,
            'allow_dynamic' => $this->allow_dynamic,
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
            'tenant' => new TenantResource($this->whenLoaded('tenant')),
            'parents' => UserResource::collection($this->whenLoaded('parents')),
            'children' => UserResource::collection($this->whenLoaded('children')),
            'tenant_contract_code' => $this->whenLoaded('tenantContract', function () {
                return $this->tenantContract ? $this->tenantContract->code : null;
            }),
        ];
    }
}
