<?php

declare(strict_types=1);

namespace Modules\Vehicle\App\resources\Admin\VehicleModelType;

use App\Traits\AdminDropdownResourceTrait;
use Illuminate\Http\Resources\Json\JsonResource;

class VehicleModelTypeDropdownResource extends JsonResource
{
    use AdminDropdownResourceTrait;

    public function toArray($request): array
    {
        return $this->adminDropdownFields($this->title);
    }
}
