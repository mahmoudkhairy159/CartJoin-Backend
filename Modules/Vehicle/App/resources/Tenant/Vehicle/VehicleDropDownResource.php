<?php

namespace Modules\Vehicle\App\resources\Tenant\Vehicle;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Driver\App\Support\FormatsDriverLicenseFields;

class VehicleDropDownResource extends JsonResource
{
    public function toArray($request)
    {

        return [
            'id' => $this->id,
            'body_type' => $this->body_type,
            'rating' => $this->rating,
            'brand' => $this->vehicleBrand->title ?? '',
            'model' => $this->vehicleModel->title ?? '',
            'type' => $this->vehicleModelType->title ?? '',
            'year' => $this->year,
            'plate_number' => $this->plate_number,
            'capacity' => $this->capacity,
            // Current location from relationship
            'current_location' => $this->currentLocation(),
            'base_image_url' => $this->base_image_url,
            'status' => $this->status?->label(),
            'current_mileage' => $this->current_mileage,
            'driver' => $this->whenLoaded('driver', function () {
                if ($this->driver) {
                    return [
                        'id' => $this->driver->id,
                        'name' => $this->driver->name,
                        'image_url' => $this->driver->image_url ?? null,
                        'phone' => $this->driver->phone,
                        'license' => $this->driver->license
                            ? [
                                'license_number' => $this->driver->license->license_number,
                                'issue_date' => $this->driver->license->issue_date,
                                'expiry_date' => $this->driver->license->expiry_date,
                                'license_class' => FormatsDriverLicenseFields::formatLicenseClasses(
                                    $this->driver->license->license_class
                                ),
                                'plate_type' => FormatsDriverLicenseFields::formatPlateTypes(
                                    $this->driver->license->plate_type
                                ),
                            ]
                            : null,
                    ];
                }

                return null;
            }),
        ];
    }
}
