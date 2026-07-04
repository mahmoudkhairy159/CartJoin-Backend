<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Services;

use Modules\Shipping\App\Models\Shipment;
use Modules\ShippingProvider\App\Contracts\ShipmentTrackingServiceInterface;

class ShipmentTrackingService implements ShipmentTrackingServiceInterface
{
    /**
     * {@inheritDoc}
     *
     * Tenant scoping happens here (Principle I): a shipment owned by tenant A
     * is invisible to tenant B's user. Returns null on miss so the controller
     * emits a 404 — never 403 — preventing tenant enumeration.
     */
    public function track(int $tenantId, int $shipmentId): ?array
    {
        $shipment = Shipment::query()
            ->where('id', $shipmentId)
            ->where('tenant_id', $tenantId)
            ->with(['events' => fn ($q) => $q->latest('occurred_at')])
            ->first();

        if (! $shipment) {
            return null;
        }

        return [
            'shipment_id' => (int) $shipment->id,
            'status' => (string) $shipment->status,
            'tracking_number' => $shipment->tracking_number,
            'events' => $shipment->events->map(fn ($event) => [
                'status' => $event->status,
                'description' => $event->description,
                'location' => $event->location,
                'occurred_at' => $event->occurred_at,
            ])->values()->all(),
        ];
    }
}
