<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Contracts;

interface ShipmentTrackingServiceInterface
{
    /**
     * Resolve tracking for the authenticated buyer in the current storefront.
     * Returns null when the shipment does not exist OR is owned by another
     * tenant (Principle I — caller maps null → 404).
     *
     * @return ?array{shipment_id: int, status: string, tracking_number: ?string, events: array<int, mixed>}
     */
    public function track(int $tenantId, int $shipmentId, int $userId): ?array;
}
