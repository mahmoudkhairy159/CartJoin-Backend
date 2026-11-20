<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

use Carbon\CarbonImmutable;
use Modules\Shipping\App\Enums\ShipmentDeliveryExceptionState;
use Modules\Shipping\App\Models\Shipment;

interface CarrierDeliveryExceptionInterface
{
    public function recordCarrier(Shipment $shipment, string $reference, ShipmentDeliveryExceptionState $state,
        CarbonImmutable $at, ?int $carrierState = null, ?int $reasonCode = null, ?int $attemptCount = null): void;
}
