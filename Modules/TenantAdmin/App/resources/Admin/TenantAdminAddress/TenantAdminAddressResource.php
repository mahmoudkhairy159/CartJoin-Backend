<?php

namespace Modules\TenantAdmin\App\resources\Admin\TenantAdminAddress;

use Illuminate\Http\Resources\Json\JsonResource;

class TenantAdminAddressResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id'          => $this->id,
            'tenant_id'   => $this->tenant_id,
            'admin_id'    => $this->admin_id,
            'type'        => $this->type,
            'label'       => $this->label,
            'phone'       => $this->phone,
            'address'     => $this->address,
            'latitude'    => $this->latitude,
            'longitude'   => $this->longitude,
            'city_id'     => $this->city_id,
            'state_id'    => $this->state_id,
            'country_id'  => $this->country_id,
            'postal_code' => $this->postal_code,
            'created_at'  => $this->created_at,
            'updated_at'  => $this->updated_at,
        ];
    }
}
