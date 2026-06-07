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
            'total_support_tickets' => $data['total_support_tickets'] ?? 0,
            'open_support_tickets' => $data['open_support_tickets'] ?? 0,
        ];
    }
}
