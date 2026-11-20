<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Resources\Tenant\OrderReturn;

use Illuminate\Http\Resources\Json\JsonResource;

class ReturnShipmentResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'carrier' => $this->carrier,
            'tracking_number' => $this->tracking_number,
            'tracking_url' => $this->tracking_url,
            'shipped_at' => $this->shipped_at,
            'received_at' => $this->received_at,
            'missing_at' => $this->missing_at,
            'missing_reason' => $this->when($request->routeIs('tenant-api.returns.*', 'admin-api.returns.*'), $this->missing_reason),
            'missing_by_id' => $this->when($request->routeIs('tenant-api.returns.*', 'admin-api.returns.*'), $this->missing_by_id),
        ];
    }
}
