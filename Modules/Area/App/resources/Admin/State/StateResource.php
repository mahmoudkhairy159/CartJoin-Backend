<?php

declare(strict_types=1);

namespace Modules\Area\App\resources\Admin\State;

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
            'name' => $this->name,
            'is_active' => $this->is_active,
            'longitude' => $this->longitude,
            'latitude' => $this->latitude,
            'updated_at' => $this->updated_at?->toISO8601String(),
            'created_at' => $this->created_at?->toISO8601String(),

            'translations' => $this->getTranslationsArray(),
        ];
    }
}
