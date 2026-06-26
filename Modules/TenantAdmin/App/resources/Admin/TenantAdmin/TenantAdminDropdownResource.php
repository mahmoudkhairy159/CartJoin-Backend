<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\resources\Admin\TenantAdmin;

use App\Traits\AdminDropdownResourceTrait;
use Illuminate\Http\Resources\Json\JsonResource;

class TenantAdminDropdownResource extends JsonResource
{
    use AdminDropdownResourceTrait;

    public function toArray($request): array
    {
        return $this->adminDropdownFields($this->name, true, $this->image_url);
    }
}
