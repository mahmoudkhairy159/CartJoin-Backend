<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\resources\Tenant\TenantAdminAddress;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Lean nested address for embed under tenant admins.
 * Standalone address detail uses {@see TenantAdminAddressResource}.
 */
class BaseTenantAdminAddressResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'label' => $this->label,
            'phone' => $this->phone,
            'address' => $this->address,
            'city_id' => $this->city_id,
            'state_id' => $this->state_id,
            'country_id' => $this->country_id,
            'postal_code' => $this->postal_code,
        ];
    }
}
