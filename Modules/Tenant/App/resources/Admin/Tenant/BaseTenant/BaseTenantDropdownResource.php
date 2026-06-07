<?php

declare(strict_types=1);

namespace Modules\Tenant\App\resources\Admin\Tenant\BaseTenant;

use App\Traits\AdminDropdownResourceTrait;
use Illuminate\Http\Resources\Json\JsonResource;

class BaseTenantDropdownResource extends JsonResource
{
    use AdminDropdownResourceTrait;

    public function toArray($request): array
    {
        return array_merge(
            $this->adminDropdownFields($this->name, true, $this->image_url),
            [
                'code' => $this->code,
            ]
        );
    }
}
