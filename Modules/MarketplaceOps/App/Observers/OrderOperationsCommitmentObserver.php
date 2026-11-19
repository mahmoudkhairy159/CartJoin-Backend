<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Observers;

use Modules\MarketplaceOps\App\Models\OrderServiceTarget;
use Modules\MarketplaceOps\App\Services\OrderOperationsCommitmentService;

final readonly class OrderOperationsCommitmentObserver
{
    public function __construct(private OrderOperationsCommitmentService $service) {}

    public function created(OrderServiceTarget $target): void
    {
        $this->service->retain($target);
    }
}
