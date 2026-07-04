<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\Inventory\App\Models\InventoryReservation;

class StockConfirmed
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly InventoryReservation $reservation,
    ) {}
}
