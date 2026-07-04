<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Contracts;

interface ShipmentTrackingServiceInterface
{
    /**
     * Resolve a shipment's tracking state for a tenant.
     * Returns null when the shipment does not exist OR is owned by another
     * tenant (Principle I — caller maps null → 404).
     *
     * @return ?array{shipment_id: int, status: string, tracking_number: ?string, events: array<int, mixed>}
     */
    public function track(int $tenantId, int $shipmentId): ?array;
}
