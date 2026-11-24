<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Events;

use Carbon\CarbonImmutable;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\Inventory\App\Models\InventoryBalance;

class LowStockThresholdReached
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly InventoryBalance $balance,
        public readonly ?string $operation = null,
        public readonly ?CarbonImmutable $occurredAt = null,
    ) {}
}
