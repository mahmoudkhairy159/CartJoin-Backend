<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\resources\Admin\ServiceCenter;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Maintenance\App\Enums\ServiceCenter\ServiceCenterStatus;

class ServiceCenterResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        $isPeriodic = $this->is_periodic ?? false;
        $isCritical = $this->is_critical ?? false;

        // Determine service type label
        $serviceTypeLabel = null;
        if ($isPeriodic && $isCritical) {
            $serviceTypeLabel = __('maintenance::app.service_type.both');
        } elseif ($isPeriodic) {
            $serviceTypeLabel = __('maintenance::app.service_type.periodic');
        } elseif ($isCritical) {
            $serviceTypeLabel = __('maintenance::app.service_type.critical');
        }

        return [
            // Basic service center information
            'id' => $this->id,
            'title' => $this->title, // relies on translatable
            'is_periodic' => $isPeriodic,
            'is_critical' => $isCritical,
            'service_type' => $serviceTypeLabel ? [
                'value' => $isPeriodic && $isCritical ? 'both' : ($isPeriodic ? 'periodic' : ($isCritical ? 'critical' : null)),
                'label' => $serviceTypeLabel,
            ] : null,
            'status' => $this->status !== null ? [
                'value' => $this->status,
                'label' => ServiceCenterStatus::tryFrom($this->status)->label(),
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
