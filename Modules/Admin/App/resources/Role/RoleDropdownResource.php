<?php

declare(strict_types=1);

namespace Modules\Admin\App\resources\Role;

use App\Traits\AdminDropdownResourceTrait;
use Illuminate\Http\Resources\Json\JsonResource;

class RoleDropdownResource extends JsonResource
{
    use AdminDropdownResourceTrait;

    public function toArray($request): array
    {
        return $this->adminDropdownFields($this->name);
    }
}
