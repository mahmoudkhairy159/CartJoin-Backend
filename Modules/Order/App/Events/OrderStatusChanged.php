<?php

declare(strict_types=1);

namespace Modules\Order\App\Events;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Models\Order;

class OrderStatusChanged
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Order $order,
        public readonly OrderStatus $from,
        public readonly OrderStatus $to,
        public readonly mixed $actor,
        public readonly ?string $comment = null,
        public readonly ?CarbonImmutable $occurredAt = null,
        public readonly bool $isTest = false,
        public readonly ?array $snapshot = null,
    ) {}
}
