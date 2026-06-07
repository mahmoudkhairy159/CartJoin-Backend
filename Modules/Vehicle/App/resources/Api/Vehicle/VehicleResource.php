<?php

namespace Modules\Vehicle\App\resources\Api\Vehicle;

use Illuminate\Http\Resources\Json\JsonResource;

class VehicleResource extends JsonResource
{
    public $diff = false;

    public function withDiff($diff = true)
    {
        $this->diff = $diff;

        return $this;
    }

    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'body_type' => $this->body_type,

            'special_options' => $this->whenLoaded('specialOptions', function () {
                return $this->specialOptions->map(function ($specialOption) {
                    return [
                        'id' => $specialOption->id,
                        'title' => $specialOption->title,
                        'image_url' => $specialOption->image_url,
                    ];
                });
            }),
            'brand' => [
                'id' => $this->vehicle_brand_id,
                'title' => $this->vehicleBrand->title ?? '',
            ],
            'model' => [
                'id' => $this->vehicle_model_id,
                'title' => $this->vehicleModel->title ?? '',
            ],
            'type' => [
                'id' => $this->vehicle_model_type_id,
                'title' => $this->vehicleModelType->title ?? '',
            ],
            'year' => $this->year,
            'plate_number' => $this->plate_number,
            'capacity' => $this->capacity,
            // Current location from relationship
            'current_location' => $this->currentLocation(),
            'base_image_url' => $this->base_image_url,
            'status' => [
                'value' => $this->status?->value,
                'label' => $this->status?->label(),
            ],
            'is_owned' => $this->is_owned,
            'current_mileage' => $this->current_mileage,
            'last_maintenance_date' => [
                'id' => $this->lastMaintenanceRoute->first()?->id,
                'maintenance_type' => $this->lastMaintenanceRoute->first()?->type,
                'date' => $this->lastMaintenanceRoute->first()?->ended_at,
            ],

            'driver' => $this->whenLoaded('driver', function () {
                return [
                    'id' => $this->driver->id,
                    'name' => $this->driver->name,
                    'email' => $this->driver->email,
                    'image_url' => $this->driver->image_url ?? null,
                    'phone' => $this->driver->phone,
                ];
            }),
            'rating' => $this->rating,
        ];
    }
}
