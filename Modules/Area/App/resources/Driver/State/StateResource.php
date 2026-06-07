<?php

namespace Modules\Area\App\resources\Driver\State;

use Illuminate\Http\Resources\Json\JsonResource;

class StateResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'country_id' => $this->country_id,
            'country_name' => $this->whenLoaded('country', function () {
                return $this->country->name;
            }),
            'code' => $this->code,
            "name" => $this->name,
        ];
    }
}
