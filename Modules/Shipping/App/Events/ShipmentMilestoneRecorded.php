<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Events;

use Carbon\CarbonImmutable;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\Shipment;

final readonly class ShipmentMilestoneRecorded
{
    public function __construct(
        public Shipment $shipment,
        public ShipmentStatus $milestone,
        public CarbonImmutable $occurredAt,
    ) {}
}
