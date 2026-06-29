<?php

declare(strict_types=1);

namespace Modules\Area\App\resources\Vendor\City;

use Illuminate\Http\Resources\Json\JsonResource;

class CityResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'country_id' => $this->country_id,
            'state_id' => $this->state_id,
            'name' => $this->name,
        ];
    }
}
