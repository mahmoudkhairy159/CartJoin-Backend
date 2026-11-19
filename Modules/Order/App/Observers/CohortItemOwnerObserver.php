<?php

declare(strict_types=1);

namespace Modules\Order\App\Observers;

use Modules\Order\App\Models\OrderItem;
use Modules\Order\App\Repositories\CohortPurchaseIdentityRepository;

final readonly class CohortItemOwnerObserver
{
    public function __construct(private CohortPurchaseIdentityRepository $repository) {}

    public function created(OrderItem $item): void
    {
        $this->repository->retainItem($item);
    }
}
