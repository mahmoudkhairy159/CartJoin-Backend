<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\resources\Admin\FuelBrand;

use Illuminate\Http\Resources\Json\JsonResource;

class FuelBrandResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            // Basic fuel brand information
            'id' => $this->id,
            'title' => $this->title, // relies on translatable
            'description' => $this->description, // relies on translatable
            'status' => $this->status !== null ? [
                'value' => $this->status,
                'label' => $this->status ? __('maintenance::app.fuel_brands.active') : __('maintenance::app.fuel_brands.inactive'),
            ] : null,
            'translations' => $this->when(
                $this->relationLoaded('translations') || isset($this->translations),
                function () {
                    return $this->getTranslationsArray();
                }
            ),
            'gas_stations_count' => $this->when(
                isset($this->gas_stations_count),
                $this->gas_stations_count
            ),

            // Timestamps
            'created_at'    => $this->created_at?->toISO8601String(),

            'updated_at'    => $this->updated_at?->toISO8601String(),
        ];
    }
}
