<?php

declare(strict_types=1);

namespace Modules\Tenant\App\resources\Tenant\TenantAdmin;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Tenant\App\resources\Tenant\TenantAdmin\TenantAdminResource;

class TenantAdminNotificationSettingResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id'                => $this->id,
            'tenant_admin_id'   => $this->tenant_admin_id,
            'app_updates'       => $this->app_updates,
            'created_at'        => $this->created_at,
            'updated_at'        => $this->updated_at,

            // Relationships
            'tenant_admin'      => $this->whenLoaded('tenantAdmin', function () {
                return new TenantAdminResource($this->tenantAdmin);
            }),
        ];
    }
}
