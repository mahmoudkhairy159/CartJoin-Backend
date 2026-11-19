<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

interface CarrierLiveBookingReadInterface
{
    public function forShipment(int $tenantId, int $shipmentId): bool;
}
