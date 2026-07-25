<?php

declare(strict_types=1);

namespace Modules\Area\App\resources\Tenant\State;

use Illuminate\Http\Resources\Json\JsonResource;

class StateResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'country_id' => $this->country_id,
            'code' => $this->code,
            'name' => $this->name,
            'country_name' => $this->whenLoaded('country', fn () => $this->country->name),
        ];
    }
}
