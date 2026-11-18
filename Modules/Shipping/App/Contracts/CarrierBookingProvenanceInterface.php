<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

/** ShippingProvider retains test booking provenance independently of editable parcel status. */
interface CarrierBookingProvenanceInterface
{
    public function hasTestBooking(int $tenantId, int $shipmentId): bool;
}
