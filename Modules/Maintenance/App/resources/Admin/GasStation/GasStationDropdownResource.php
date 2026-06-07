<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\resources\Admin\GasStation;

use App\Traits\AdminDropdownResourceTrait;
use Illuminate\Http\Resources\Json\JsonResource;

class GasStationDropdownResource extends JsonResource
{
    use AdminDropdownResourceTrait;

    public function toArray($request): array
    {
        return $this->adminDropdownFields($this->title);
    }
}
