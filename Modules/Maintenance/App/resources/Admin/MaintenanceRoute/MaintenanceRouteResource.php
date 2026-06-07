<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\resources\Admin\MaintenanceRoute;

use Illuminate\Http\Resources\Json\JsonResource;

class MaintenanceRouteResource extends JsonResource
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

            'scheduled_maintenance_time' => $this->scheduled_maintenance_time,

            // Driver information
            'driver' => $this->whenLoaded('driver', function () {
                if (! $this->driver) {
                    return null;
                }

                return [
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
                ];
            }),

            // Vehicle information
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

            // Service center information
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

            // Start point information
            'start_point' => [
                'started_at' => $this->started_at,
                'latitude' => $this->start_latitude,
                'longitude' => $this->start_longitude,
                'kilometers' => $this->start_kilometers,
                'odometer_image_url' => $this->start_odometer_image_url,
            ],

            // End point information
            'end_point' => [
                'ended_at' => $this->ended_at,
                'latitude' => $this->end_latitude,
                'longitude' => $this->end_longitude,
                'kilometers' => $this->end_kilometers,
                'odometer_image_url' => $this->end_odometer_image_url,
            ],

            // Attachments
            'maintenance_receipt_image_url' => $this->maintenance_receipt_image_url,

            // Additional information
            'notes' => $this->notes,

            // Reviewed by
            'reviewed_by' => $this->reviewedBy ? [
                'id' => $this->reviewedBy->id,
                'name' => $this->reviewedBy->name,
                'image_url' => $this->reviewedBy->image_url,
            ] : null,
            'reviewed_at' => $this->reviewed_at,

            // Created by
            'created_by' => $this->createdBy ? [
                'id' => $this->createdBy->id,
                'name' => $this->createdBy->name,
                'image_url' => $this->createdBy->image_url,
            ] : null,

            // Timestamps
            'created_at' => $this->created_at?->toISO8601String(),

            'updated_at' => $this->updated_at?->toISO8601String(),
        ];
    }
}
