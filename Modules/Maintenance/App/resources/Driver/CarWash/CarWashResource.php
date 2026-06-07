<?php

namespace Modules\Maintenance\App\resources\Driver\CarWash;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Maintenance\App\Enums\CarWash\CarWashStatus;

class CarWashResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            // Basic car wash information
            'id' => $this->id,
            'title' => $this->title, // relies on translatable
            'status' => $this->status !== null ? [
                'value' => $this->status,
                'label' => CarWashStatus::tryFrom($this->status)->label(),
            ] : null,
            'state' => $this->state_id !== null ? [
                'id' => $this->state_id,
                'name' => $this->state?->name,
            ] : null,
            'city' => $this->city_id !== null ? [
                'id' => $this->city_id,
                'name' => $this->city?->name,
            ] : null,
            'address' => $this->address,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'distance' => isset($this->distance) ? number_format((float) $this->distance, 2).' km' : null,

            // Timestamps
            'created_at' => $this->created_at?->toISO8601String(),

            'updated_at' => $this->updated_at?->toISO8601String(),
        ];
    }
}
