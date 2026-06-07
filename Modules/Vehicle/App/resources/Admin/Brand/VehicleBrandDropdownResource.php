<?php

declare(strict_types=1);

namespace Modules\Vehicle\App\resources\Admin\Brand;

use App\Traits\AdminDropdownResourceTrait;
use Illuminate\Http\Resources\Json\JsonResource;

class VehicleBrandDropdownResource extends JsonResource
{
    use AdminDropdownResourceTrait;

    public function toArray($request): array
    {
        return $this->adminDropdownFields($this->title, true, $this->logo_white_url);
    }
}
