<?php

namespace Modules\Driver\App\resources\Admin\Driver;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Driver\App\Support\FormatsDriverLicenseFields;
use Modules\Vehicle\App\Enums\VehicleBodyTypeEnum;

class ShortDriverResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'image_url' => $this->image_url,
            'phone' => $this->phone,
            'status' => $this->status,
            'blocked' => $this->blocked,
            'rating' => $this->rating,
            'plate_type' => $this->license
                ? FormatsDriverLicenseFields::formatPlateTypes($this->license->plate_type)
                : [],
            'license_class' => $this->license
                ? FormatsDriverLicenseFields::formatLicenseClasses($this->license->license_class)
                : [],
            'vehicle' => $this->whenLoaded('vehicle', function () {
                $vehicle = $this->vehicle;

                return [
                    'id' => $vehicle->id,
                    'plate_number' => $vehicle->plate_number ?? null,
                    'brand' => $vehicle->vehicleBrand?->title ?? null,
                    'model' => $vehicle->vehicleModel?->title ?? null,
                    'type' => $vehicle->vehicleModelType?->title ?? null,
                    'body_type' => ($vehicle->body_type instanceof VehicleBodyTypeEnum)
                        ? [
                            'value' => $vehicle->body_type->value,
                            'label' => $vehicle->body_type->label(),
                        ]
                        : (is_int($vehicle->body_type)
                            ? [
                                'value' => $vehicle->body_type,
                                'label' => VehicleBodyTypeEnum::tryFrom($vehicle->body_type)?->label(),
                            ]
                            : null
                        ),
                    'year' => $vehicle->year ?? null,
                ];
            }),
        ];
    }
}
