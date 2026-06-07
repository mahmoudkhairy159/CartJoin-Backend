<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\resources\Driver\Emergency;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Maintenance\App\resources\Driver\MaintenanceRoute\MaintenanceRouteResource;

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
            'trip' => $this->whenLoaded('trip', function () {
                return $this->trip ? [
                    'id' => $this->trip->id,
                    'code' => $this->trip->code ?? null,
                ] : null;
            }),
            'vehicle' => $this->whenLoaded('vehicle', function () {
                return $this->vehicle ? [
                    'id' => $this->vehicle->id,
                    'plate_number' => $this->vehicle->plate_number,
                ] : null;
            }),
            'service_center' => $this->whenLoaded('serviceCenter', function () {
                return $this->serviceCenter ? [
                    'id' => $this->serviceCenter->id,
                    'title' => $this->serviceCenter->translate()?->title ?? $this->serviceCenter->title ?? null,
                    'address' => $this->serviceCenter->address,
                    'latitude' => $this->serviceCenter->latitude,
                    'longitude' => $this->serviceCenter->longitude,
                ] : null;
            }),
            'maintenance_route_id' => $this->maintenance_route_id,
            'maintenance_route' => $this->whenLoaded('maintenanceRoute', function () {
                return new MaintenanceRouteResource($this->maintenanceRoute);
            }),
            'replacement_driver' => $this->whenLoaded('replacementDriver', function () {
                return $this->replacementDriver ? [
                    'id' => $this->replacementDriver->id,
                    'name' => $this->replacementDriver->name ?? null,
                    'phone' => $this->replacementDriver->phone ?? null,
                ] : null;
            }),
            'replacement_vehicle' => $this->whenLoaded('replacementVehicle', function () {
                return $this->replacementVehicle ? [
                    'id' => $this->replacementVehicle->id,
                    'plate_number' => $this->replacementVehicle->plate_number,
                ] : null;
            }),
            'support' => [
                'type' => $this->support_type?->value,
                'type_label' => $this->support_type?->label(),
                'name' => $this->support_name,
                'phone' => $this->support_phone,
            ],
            'reported_at' => $this->reported_at,
            'acknowledged_at' => $this->acknowledged_at,
            'resolved_at' => $this->resolved_at,
            'created_at'    => $this->created_at?->toISO8601String(),

            'updated_at'    => $this->updated_at?->toISO8601String(),
        ];
    }
}
