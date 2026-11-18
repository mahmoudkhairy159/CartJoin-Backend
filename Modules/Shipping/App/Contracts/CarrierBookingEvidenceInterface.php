<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

/** ShippingProvider supplies this read port; absence must not authorize a void. */
interface CarrierBookingEvidenceInterface
{
    public function hasBooking(int $tenantId, int $shipmentId): bool;
}
