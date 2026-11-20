<?php

declare(strict_types=1);

namespace Modules\Shipping\App\resources\User\Shipment;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shipping\App\Http\Resources\Shared\ShipmentDeliveryExceptionResource;
use Modules\Shipping\App\resources\Tenant\ShipmentEvent\ShipmentEventResource;

/**
 * User-facing shipment tracking view. Omits tenant/vendor internals.
 */
class ShipmentResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status?->value,
            'verified_status' => $this->verified_status?->value,
            'verified_status_at' => $this->verified_status_at,
            'delivery_exception' => $this->whenLoaded('deliveryException',
                fn () => ShipmentDeliveryExceptionResource::forRead($this->deliveryException)),
            'status_label' => $this->voided_at ? __('shipping::app.fulfillment.voided_label') : $this->status?->label(),
            'is_voided' => $this->voided_at ? 1 : 0,
            'voided_at' => $this->voided_at,
            'carrier' => $this->carrier,
            'tracking_number' => $this->tracking_number,
            'tracking_url' => $this->tracking_url,
            'shipped_at' => $this->shipped_at,
            'delivered_at' => $this->delivered_at,
            'events' => $this->whenLoaded('events', fn () => ShipmentEventResource::collection($this->events)),
        ];
    }
}
