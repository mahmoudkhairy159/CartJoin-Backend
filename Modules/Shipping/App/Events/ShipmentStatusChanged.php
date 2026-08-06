<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\Shipment;

final class ShipmentStatusChanged
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Shipment $shipment,
        public readonly ShipmentStatus $from,
        public readonly ShipmentStatus $to,
    ) {}
}
