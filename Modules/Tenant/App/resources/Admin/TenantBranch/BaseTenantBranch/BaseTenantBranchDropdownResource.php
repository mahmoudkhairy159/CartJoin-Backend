<?php

declare(strict_types=1);

namespace Modules\Tenant\App\resources\Admin\TenantBranch\BaseTenantBranch;

use App\Traits\AdminDropdownResourceTrait;
use Illuminate\Http\Resources\Json\JsonResource;

class BaseTenantBranchDropdownResource extends JsonResource
{
    use AdminDropdownResourceTrait;

    public function toArray($request): array
    {
        return $this->adminDropdownFields($this->name);
    }
}
