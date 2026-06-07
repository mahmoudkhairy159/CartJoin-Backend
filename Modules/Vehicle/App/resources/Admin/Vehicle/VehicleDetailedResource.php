<?php

namespace Modules\Vehicle\App\resources\Admin\Vehicle;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Driver\App\Support\FormatsDriverLicenseFields;
use Modules\Vehicle\App\Enums\FuelTypeEnum;

class VehicleDetailedResource extends JsonResource
{
    public function toArray($request)
    {

        return [
            'id' => $this->id,
            'body_type' => [
                'value' => $this->body_type?->value,
                'label' => $this->body_type?->label(),
            ],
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
            'country' => [
                'id' => $this->country_id,
                'name' => $this->country->name ?? '',
            ],

            'year' => $this->year,
            'plate_number' => $this->plate_number,
            'capacity' => $this->capacity,
            'fuel_type' => [
                'value' => $this->fuel_type,
                'label' => $this->fuel_type ? (FuelTypeEnum::tryFrom($this->fuel_type)?->label() ?? $this->fuel_type) : null,
            ],
            'base_image_url' => $this->base_image_url,
            'status' => [
                'value' => $this->status?->value,
                'label' => $this->status?->label(),
            ],
            'is_owned' => $this->is_owned,

            'current_mileage' => $this->current_mileage,
            'gearbox' => [
                'value' => $this->gearbox?->value,
                'label' => $this->gearbox?->label(),
            ],
            'last_maintenance_date' => [
                'id' => $this->lastMaintenanceRoute->first()?->id,
                'maintenance_type' => $this->lastMaintenanceRoute->first()?->type,
                'date' => $this->lastMaintenanceRoute->first()?->ended_at,
            ],

            // Current location from relationship
            'current_location' => $this->currentLocation(),
            'current_trip' => [],
            'insurance_expiry' => $this->insurance_expiry,
            'registration_expiry' => $this->registration_expiry,
            'driver' => $this->whenLoaded('driver', function () {
                if ($this->driver) {
                    return [
                        'id' => $this->driver->id,
                        'name' => $this->driver->name,
                        'image_url' => $this->driver->image_url ?? null,
                        'phone' => $this->driver->phone,
                        'plate_type' => $this->driver->relationLoaded('license') && $this->driver->license
                            ? FormatsDriverLicenseFields::formatPlateTypes($this->driver->license->plate_type)
                            : [],
                        'license_class' => $this->driver->relationLoaded('license') && $this->driver->license
                            ? FormatsDriverLicenseFields::formatLicenseClasses($this->driver->license->license_class)
                            : [],
                    ];
                }

                return null;
            }),

            'created_by' => $this->whenLoaded('createdBy', function () {
                return [
                    'id' => $this->createdBy->id,
                    'name' => $this->createdBy->name,
                ];
            }),

            'updated_by' => $this->whenLoaded('updatedBy', function () {
                return [
                    'id' => $this->updatedBy->id,
                    'name' => $this->updatedBy->name,
                ];
            }),
            'created_at' => $this->created_at?->toISO8601String(),

            'updated_at' => $this->updated_at?->toISO8601String(),
            'rating' => $this->rating,
        ];
    }
}
