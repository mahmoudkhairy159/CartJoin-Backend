<?php

declare(strict_types=1);

namespace Modules\Order\App\Observers;

use Modules\Order\App\Contracts\CohortPurchaseIdentityRepositoryInterface;
use Modules\Order\App\Models\OrderItem;

final readonly class CohortItemOwnerObserver
{
    public function __construct(private CohortPurchaseIdentityRepositoryInterface $repository) {}

    public function created(OrderItem $item): void
    {
        $this->repository->retainItem($item);
    }
}
