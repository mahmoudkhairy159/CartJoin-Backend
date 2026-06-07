<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\resources\Driver\ServiceRoute;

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
            'created_at'    => $this->created_at?->toISO8601String(),

            'updated_at'    => $this->updated_at?->toISO8601String(),
        ];
    }
}
