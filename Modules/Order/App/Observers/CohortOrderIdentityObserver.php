<?php

declare(strict_types=1);

namespace Modules\Order\App\Observers;

use Modules\Order\App\Contracts\CohortPurchaseIdentityRepositoryInterface;
use Modules\Order\App\Models\Order;

final readonly class CohortOrderIdentityObserver
{
    public function __construct(private CohortPurchaseIdentityRepositoryInterface $repository) {}

    public function created(Order $order): void
    {
        if (! $order->isReplacement()) {
            $this->repository->retainOrder($order);
        }
    }
}
