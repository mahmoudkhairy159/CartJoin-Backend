<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Listeners;

use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Events\ShipmentStatusChanged;
use Modules\Shipping\App\Jobs\NotifyBuyerOfShipment;

final class QueueShipmentMilestoneNotice
{
    public function handle(ShipmentStatusChanged $event): void
    {
        if (in_array($event->to, [ShipmentStatus::DISPATCHED, ShipmentStatus::DELIVERED], true)
            && $event->shipment->verified_status === $event->to) {
            NotifyBuyerOfShipment::dispatch((int) $event->shipment->tenant_id, (int) $event->shipment->id, $event->to)->afterCommit();
        }
    }
}
