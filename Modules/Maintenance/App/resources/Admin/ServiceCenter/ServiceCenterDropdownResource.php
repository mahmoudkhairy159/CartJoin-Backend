<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\resources\Admin\ServiceCenter;

use App\Traits\AdminDropdownResourceTrait;
use Illuminate\Http\Resources\Json\JsonResource;

class ServiceCenterDropdownResource extends JsonResource
{
    use AdminDropdownResourceTrait;

    public function toArray($request): array
    {
        return $this->adminDropdownFields($this->title);
    }
}
