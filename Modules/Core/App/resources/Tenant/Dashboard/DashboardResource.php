<?php

namespace Modules\Core\App\resources\Tenant\Dashboard;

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
            'total_users' => $data['total_users'] ?? 0,
            'new_user_added_this_month' => $data['new_user_added_this_month'] ?? 0,
            'total_trips' => $data['total_trips'] ?? 0,
            'new_trip_added_this_month' => $data['new_trip_added_this_month'] ?? 0,
            'total_route_shifts' => $data['total_route_shifts'] ?? 0,
            'new_route_shift_added_this_month' => $data['new_route_shift_added_this_month'] ?? 0,
            'total_trip_requests' => $data['total_trip_requests'] ?? 0,
            'new_trip_requests' => $data['new_trip_requests'] ?? 0,
            'total_tenant_routes' => $data['total_tenant_routes'] ?? 0,
            'new_tenant_routes_added_this_month' => $data['new_tenant_routes_added_this_month'] ?? 0,
            'top_tenants_routes' => $data['top_tenants_routes'] ?? [],
            'trips_statistics_per_month' => $data['trips_statistics_per_month'] ?? [],
        ];
    }
}
