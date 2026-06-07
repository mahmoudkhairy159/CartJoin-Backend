<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\resources\Driver\MaintenanceRoute;

use Illuminate\Http\Resources\Json\JsonResource;

class MaintenanceRouteResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type?->value,
            'type_label' => $this->type?->label(),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'scheduled_maintenance_time' => $this->scheduled_maintenance_time,
            'service_center' => $this->whenLoaded('serviceCenter', function () {
                return $this->serviceCenter ? [
                    'id' => $this->serviceCenter->id,
                    'title' => $this->serviceCenter->translate()?->title ?? $this->serviceCenter->title ?? null,
                    'address' => $this->serviceCenter->address,
                    'latitude' => $this->serviceCenter->latitude,
                    'longitude' => $this->serviceCenter->longitude,
                ] : null;
            }),
            'start_point' => [
                'started_at' => $this->started_at,
                'latitude' => $this->start_latitude,
                'longitude' => $this->start_longitude,
                'kilometers' => $this->start_kilometers,
                'odometer_image_url' => $this->start_odometer_image_url,
            ],
            'end_point' => [
                'ended_at' => $this->ended_at,
                'latitude' => $this->end_latitude,
                'longitude' => $this->end_longitude,
                'kilometers' => $this->end_kilometers,
                'odometer_image_url' => $this->end_odometer_image_url,
            ],
            'maintenance_receipt_image_url' => $this->maintenance_receipt_image_url,
            'notes' => $this->notes,
            // Created by
            'created_by' => $this->createdBy ? [
                'id' => $this->createdBy->id,
                'name' => $this->createdBy->name,
                'image_url' => $this->createdBy->image_url,
            ] : null,
            // Reviewed by
            'reviewed_by' => $this->reviewedBy ? [
                'id' => $this->reviewedBy->id,
                'name' => $this->reviewedBy->name,
                'image_url' => $this->reviewedBy->image_url,
            ] : null,
            'reviewed_at' => $this->reviewed_at,
            'created_at'    => $this->created_at?->toISO8601String(),

            'updated_at'    => $this->updated_at?->toISO8601String(),
        ];
    }
}
