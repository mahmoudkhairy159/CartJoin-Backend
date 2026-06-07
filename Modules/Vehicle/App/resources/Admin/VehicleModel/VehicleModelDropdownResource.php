<?php

declare(strict_types=1);

namespace Modules\Vehicle\App\resources\Admin\VehicleModel;

use App\Traits\AdminDropdownResourceTrait;
use Illuminate\Http\Resources\Json\JsonResource;

class VehicleModelDropdownResource extends JsonResource
{
    use AdminDropdownResourceTrait;

    public function toArray($request): array
    {
        return $this->adminDropdownFields($this->title, true, $this->base_image_url);
    }
}
