<?php

declare(strict_types=1);

namespace Modules\Commission\App\Listeners;

use Modules\Commission\App\Actions\CreateOrderItemCommissionAction;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Events\OrderConfirmed;

final class OnOrderConfirmedListener
{
    public function __construct(private readonly CreateOrderItemCommissionAction $capture) {}

    public function handle(OrderConfirmed $event): void
    {
        // Record the rate and category inside the confirmation transaction.
        // Only the later, separate funding step can make the fee payable.
        if ($event->order->status !== OrderStatus::PENDING) {
            $this->capture->executeForOrder($event->order);
        }
    }
}
