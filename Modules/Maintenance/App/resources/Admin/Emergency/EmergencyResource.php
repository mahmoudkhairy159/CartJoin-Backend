<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\resources\Admin\Emergency;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Driver\App\Support\FormatsDriverLicenseFields;

class EmergencyResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'emergency_code' => $this->emergency_code,
            'type' => $this->type?->value,
            'type_label' => $this->type?->label(),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'priority' => $this->priority?->value,
            'priority_label' => $this->priority?->label(),
            'description' => $this->description,
            'attachment_url' => $this->attachment_url,
            'location' => [
                'latitude' => $this->latitude,
                'longitude' => $this->longitude,
                'address' => $this->address,
            ],
            'driver' => $this->whenLoaded('driver', function () {
                if (! $this->driver) {
                    return null;
                }

                $driver = $this->driver;

                return [
                    'id' => $driver->id,
                    'name' => $driver->name ?? null,
                    'phone' => $driver->phone ?? null,
                    'image_url' => $driver->image_url ?? null,
                    'license' => $driver->relationLoaded('license') && $driver->license ? [
                        'id' => $driver->license->id,
                        'image_url' => $driver->license->image_url,
                        'license_number' => $driver->license->license_number,
                        'issue_date' => $driver->license->issue_date,
                        'expiry_date' => $driver->license->expiry_date,
                        'plate_type' => FormatsDriverLicenseFields::formatPlateTypes($driver->license->plate_type),
                        'license_class' => FormatsDriverLicenseFields::formatLicenseClasses($driver->license->license_class),
                        'issuing_authority' => $driver->license->issuing_authority,
                        'is_valid' => $driver->license->is_valid,
                        'restrictions' => $driver->license->restrictions,
                        'notes' => $driver->license->notes,
                        'created_by' => $driver->license->created_by,
                        'updated_by' => $driver->license->updated_by,
                        'created_at' => $driver->license->created_at,
                        'updated_at' => $driver->license->updated_at,
                    ] : null,

                ];
            }),
            'vehicle' => $this->whenLoaded('vehicle', function () {
                if (! $this->vehicle) {
                    return null;
                }

                return [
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
                ];
            }),
            'trip' => $this->whenLoaded('trip', function () {
                return $this->trip ? [
                    'id' => $this->trip->id,
                    'code' => $this->trip->code ?? null,
                ] : null;
            }),
            'service_center' => $this->whenLoaded('serviceCenter', function () {
                if (! $this->serviceCenter) {
                    return null;
                }

                return [
                    'id' => $this->serviceCenter->id,
                    'title' => $this->serviceCenter->translate()?->title ?? $this->serviceCenter->title ?? null,
                    'address' => $this->serviceCenter->address,
                    'latitude' => $this->serviceCenter->latitude,
                    'longitude' => $this->serviceCenter->longitude,
                    'is_periodic' => (bool) $this->serviceCenter->is_periodic,
                    'is_critical' => (bool) $this->serviceCenter->is_critical,
                ];
            }),
            'replacement_driver' => $this->whenLoaded('replacementDriver', function () {
                if (! $this->replacementDriver) {
                    return null;
                }

                return [
                    'id' => $this->replacementDriver->id,
                    'name' => $this->replacementDriver->name ?? null,
                    'phone' => $this->replacementDriver->phone ?? null,
                    'image_url' => $this->replacementDriver->image_url ?? null,
                ];
            }),
            'replacement_vehicle' => $this->whenLoaded('replacementVehicle', function () {
                if (! $this->replacementVehicle) {
                    return null;
                }

                return [
                    'id' => $this->replacementVehicle->id,
                    'plate_number' => $this->replacementVehicle->plate_number,
                    'brand' => $this->replacementVehicle->vehicleBrand?->title ?? null,
                    'model' => $this->replacementVehicle->vehicleModel?->title ?? null,
                ];
            }),
            'support' => [
                'type' => $this->support_type?->value,
                'type_label' => $this->support_type?->label(),
                'name' => $this->support_name,
                'phone' => $this->support_phone,
            ],
            'reviewed_by' => $this->whenLoaded('reviewedBy', function () {
                return $this->reviewedBy ? [
                    'id' => $this->reviewedBy->id,
                    'name' => $this->reviewedBy->name ?? null,
                    'email' => $this->reviewedBy->email ?? null,
                ] : null;
            }),
            'reported_at' => $this->reported_at,
            'acknowledged_at' => $this->acknowledged_at,
            'resolved_at' => $this->resolved_at,
            'created_at' => $this->created_at?->toISO8601String(),

            'updated_at' => $this->updated_at?->toISO8601String(),
        ];
    }
}
