<?php

namespace Modules\Core\App\resources\Admin\Dashboard;

use Illuminate\Http\Resources\Json\JsonResource;

class DashboardResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        // Handle both array and object access
        $data = is_array($this->resource) ? $this->resource : (array) $this->resource;

        return [
            'total_drivers' => $data['total_drivers'] ?? 0,
            'new_driver_added_this_month' => $data['new_driver_added_this_month'] ?? 0,
            'total_vehicles' => $data['total_vehicles'] ?? 0,
            'new_vehicle_added_this_month' => $data['new_vehicle_added_this_month'] ?? 0,
            'total_emergencies' => $data['total_emergencies'] ?? 0,
            'live_emergencies' => $data['live_emergencies'] ?? 0,
            'total_trip_requests' => $data['total_trip_requests'] ?? 0,
            'new_trip_requests' => $data['new_trip_requests'] ?? 0,
            'total_trips' => $data['total_trips'] ?? 0,
            'top_tenants_trips' => $data['top_tenants_trips'] ?? [],
            'trips_statistics_per_month' => $data['trips_statistics_per_month'] ?? [],
        ];
    }
}
