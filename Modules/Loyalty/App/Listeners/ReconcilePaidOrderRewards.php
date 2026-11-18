<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Listeners;

use Modules\Loyalty\App\Contracts\OrderRewardReconciliationInterface;
use Modules\Payment\App\Events\PaymentSucceeded;

final class ReconcilePaidOrderRewards
{
    public function __construct(private readonly OrderRewardReconciliationInterface $rewards) {}

    public function handle(PaymentSucceeded $event): void
    {
        foreach ($event->payment->affectedOrderIds() as $orderId) {
            $this->rewards->request((int) $event->payment->tenant_id, $orderId,
                ($event->payment->metadata['is_test'] ?? false) === true);
        }
    }
}
