<?php

namespace Modules\Vehicle\App\resources\Admin\Vehicle;

use Illuminate\Http\Resources\Json\JsonResource;

class VehicleResource extends JsonResource
{
    public function toArray($request)
    {

        return [
            'id' => $this->id,
            'body_type' => $this->body_type,
            'rating' => $this->rating,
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
            // Current location from relationship
            'current_location' => $this->currentLocation(),

            'created_by' => $this->whenLoaded('createdBy', function () {
                return [
                    'id' => $this->createdBy->id,
                    'name' => $this->createdBy->name,
                    'datetime' => $this->created_at,
                ];
            }),
            'updated_by' => $this->whenLoaded('updatedBy', function () {
                return [
                    'id' => $this->updatedBy->id,
                    'name' => $this->updatedBy->name,
                    'datetime' => $this->updated_at,
                ];
            }),

            'driver' => $this->whenLoaded('driver', function () {
                return [
                    'id' => $this->driver->id,
                    'name' => $this->driver->name,
                    'email' => $this->driver->email,
                    'image_url' => $this->driver->image_url ?? null,
                    'phone' => $this->driver->phone,
                ];
            }),
        ];
    }
}
