<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\resources\Admin\GasStation;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Maintenance\App\Enums\GasStation\GasStationStatus;

class GasStationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        $isPetrol = $this->is_petrol ?? false;
        $isGas = $this->is_gas ?? false;

        // Determine fuel type label
        $fuelTypeLabel = null;
        if ($isPetrol && $isGas) {
            $fuelTypeLabel = __('maintenance::app.gas_stations.both');
        } elseif ($isPetrol) {
            $fuelTypeLabel = __('maintenance::app.gas_stations.petrol');
        } elseif ($isGas) {
            $fuelTypeLabel = __('maintenance::app.gas_stations.gas');
        }

        return [
            // Basic gas station information
            'id' => $this->id,
            'title' => $this->title, // relies on translatable
            'is_petrol' => $isPetrol,
            'is_gas' => $isGas,
            'fuel_type' => $fuelTypeLabel ? [
                'value' => $isPetrol && $isGas ? 'both' : ($isPetrol ? 'petrol' : ($isGas ? 'gas' : null)),
                'label' => $fuelTypeLabel,
            ] : null,
            'status' => $this->status !== null ? [
                'value' => $this->status,
                'label' => GasStationStatus::tryFrom($this->status)->label(),
            ] : null,
            'fuel_brand' => $this->fuel_brand_id !== null && $this->relationLoaded('fuelBrand') && $this->fuelBrand ? [
                'id' => $this->fuel_brand_id,
                'title' => $this->fuelBrand->title,
            ] : null,
            'state' => $this->state_id !== null ? [
                'id' => $this->state_id,
                'name' => $this->state?->name,
            ] : null,
            'city' => $this->city_id !== null ? [
                'id' => $this->city_id,
                'name' => $this->city?->name,
            ] : null,
            'address' => $this->address,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'translations' => $this->when(
                $this->relationLoaded('translations') || isset($this->translations),
                function () {
                    return $this->getTranslationsArray();
                }
            ),

            // Timestamps
            'created_at' => $this->created_at?->toISO8601String(),

            'updated_at' => $this->updated_at?->toISO8601String(),
        ];
    }
}
