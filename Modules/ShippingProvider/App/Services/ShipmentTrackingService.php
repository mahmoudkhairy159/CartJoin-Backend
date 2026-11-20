<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Modules\Shipping\App\Contracts\ShipmentServiceInterface;
use Modules\Shipping\App\Http\Resources\Shared\ShipmentDeliveryExceptionResource;
use Modules\ShippingProvider\App\Contracts\ShipmentTrackingServiceInterface;

final class ShipmentTrackingService implements ShipmentTrackingServiceInterface
{
    public function __construct(private readonly ShipmentServiceInterface $shipments) {}

    public function track(int $tenantId, int $shipmentId, int $userId): ?array
    {
        try {
            $shipment = $this->shipments->findForUser($userId, $shipmentId);
        } catch (ModelNotFoundException) {
            return null;
        }
        if ((int) $shipment->tenant_id !== $tenantId) {
            return null;
        }

        return [
            'shipment_id' => (int) $shipment->id,
            'status' => (string) $shipment->status->value,
            'status_label' => $shipment->status->label(),
            'verified_status' => $shipment->verified_status?->value,
            'verified_status_at' => $shipment->verified_status_at?->toIso8601String(),
            'delivery_exception' => ShipmentDeliveryExceptionResource::forRead($shipment->deliveryException),
            'carrier' => $shipment->carrier,
            'tracking_number' => $shipment->tracking_number,
            'events' => $shipment->events->sortByDesc('occurred_at')->map(fn ($event) => [
                'status' => $event->status instanceof \BackedEnum ? (string) $event->status->value : (string) $event->status,
                'description' => $event->description, 'location' => $event->location,
                'occurred_at' => $event->occurred_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }
}
