<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\resources\Tenant\TenantRole\BaseTenantRole;

use App\Traits\AdminDropdownResourceTrait;
use Illuminate\Http\Resources\Json\JsonResource;

class BaseTenantRoleDropdownResource extends JsonResource
{
    use AdminDropdownResourceTrait;

    public function toArray($request): array
    {
        return $this->adminDropdownFields($this->name);
    }
}
