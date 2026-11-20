<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

use Modules\Shipping\App\DTOs\VerifiedCarrierObservation;
use Modules\Shipping\App\Models\ShipmentFulfillmentEvidence;

interface CarrierObservationInterface
{
    public function recordCarrier(VerifiedCarrierObservation $observation): ?ShipmentFulfillmentEvidence;
}
