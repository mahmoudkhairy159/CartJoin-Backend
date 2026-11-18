<?php

declare(strict_types=1);

namespace Modules\Order\App\Events;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\Order\App\Models\Order;

class OrderDelivered
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Order $order,
        public readonly bool $isTest = false,
        public readonly ?CarbonImmutable $occurredAt = null,
        public readonly ?array $snapshot = null,
    ) {}
}
