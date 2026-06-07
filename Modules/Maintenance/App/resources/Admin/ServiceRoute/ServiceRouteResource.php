<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\resources\Admin\ServiceRoute;

use Illuminate\Http\Resources\Json\JsonResource;

class ServiceRouteResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            // Basic fields
            'id' => $this->id,
            'type' => $this->type?->value,
            'type_label' => $this->type?->label(),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),

            // Driver information
            'driver' => $this->whenLoaded('driver', function () {
                return $this->driver ? [
                    'id' => $this->driver->id,
                    'name' => $this->driver->name ?? null,
                    'phone' => $this->driver->phone ?? null,
                    'image_url' => $this->driver->image_url ?? null,
                    'license' => $this->driver->license ? [
                        'license_number' => $this->driver->license->license_number,
                        'issue_date' => $this->driver->license->issue_date,
                        'expiry_date' => $this->driver->license->expiry_date,
                        'plate_type' => \Modules\Driver\App\Support\FormatsDriverLicenseFields::formatPlateTypes(
                            $this->driver->license->plate_type
                        ),
                        'license_class' => \Modules\Driver\App\Support\FormatsDriverLicenseFields::formatLicenseClasses(
                            $this->driver->license->license_class
                        ),
                    ] : null,

                ] : null;
            }),

            // Vehicle information
            'vehicle' => $this->whenLoaded('vehicle', function () {
                return $this->vehicle ? [
                    'id' => $this->vehicle->id,
                    'plate_number' => $this->vehicle->plate_number,
                    'brand' => $this->vehicle->vehicleBrand?->title ?? null,
                    'model' => $this->vehicle->vehicleModel?->title ?? null,
                    'type' => $this->vehicle->vehicleModelType?->title ?? null,
                    'year' => $this->vehicle->year,
                    'base_image_url' => $this->vehicle->base_image_url,
                    'status' => $this->vehicle->status,
                    'current_mileage' => $this->vehicle->current_mileage,
                    'image_url' => $this->vehicle->image_url,
                ] : null;
            }),

            // Destination (polymorphic)
            'destination' => $this->whenLoaded('destination', function () {
                return $this->destination ? [
                    'type' => $this->destination_type,
                    'id' => $this->destination_id,
                    'title' => $this->destination->title ?? ($this->destination->translate()?->title ?? null),
                    'address' => $this->destination->address ?? null,
                    'latitude' => $this->destination->latitude ?? null,
                    'longitude' => $this->destination->longitude ?? null,
                ] : null;
            }),

            // Start point information
            'start_point' => [
                'started_at' => $this->started_at,
                'latitude' => $this->start_latitude,
                'longitude' => $this->start_longitude,
                'kilometers' => $this->start_kilometers,
                'fuel_level' => $this->start_fuel_level,
                'odometer_image_url' => $this->start_odometer_image_url,
            ],

            // End point information
            'end_point' => [
                'ended_at' => $this->ended_at,
                'latitude' => $this->end_latitude,
                'longitude' => $this->end_longitude,
                'kilometers' => $this->end_kilometers,
                'fuel_level' => $this->end_fuel_level,
                'odometer_image_url' => $this->end_odometer_image_url,
            ],

            // Fuel attachments
            'fuel_receipt_image_url' => $this->fuel_receipt_image_url,
            'gas_pump_image_url' => $this->gas_pump_image_url,

            // Additional information
            'notes' => $this->notes,

            // Timestamps
            'created_at' => $this->created_at?->toISO8601String(),

            'updated_at' => $this->updated_at?->toISO8601String(),
        ];
    }
}
