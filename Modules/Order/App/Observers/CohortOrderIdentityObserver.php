<?php

declare(strict_types=1);

namespace Modules\Order\App\Observers;

use Modules\Order\App\Models\Order;
use Modules\Order\App\Repositories\CohortPurchaseIdentityRepository;

final readonly class CohortOrderIdentityObserver
{
    public function __construct(private CohortPurchaseIdentityRepository $repository) {}

    public function created(Order $order): void
    {
        if (! $order->isReplacement()) {
            $this->repository->retainOrder($order);
        }
    }
}
