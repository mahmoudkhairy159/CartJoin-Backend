<?php

declare(strict_types=1);

namespace Modules\Vehicle\App\resources\Admin\Vehicle;

use App\Traits\AdminDropdownResourceTrait;
use Illuminate\Http\Resources\Json\JsonResource;

class VehicleDropDownResource extends JsonResource
{
    use AdminDropdownResourceTrait;

    public function toArray($request): array
    {
        $name = trim(implode(' ', array_filter([
            $this->vehicleBrand?->title,
            $this->vehicleModel?->title,
            $this->plate_number,
        ]))) ?: 'Vehicle #'.$this->id;

        return array_merge(
            $this->adminDropdownFields($name, true, $this->base_image_url),
            [
                'plate_number' => $this->plate_number,
            ]
        );
    }
}
