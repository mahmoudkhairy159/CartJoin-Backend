<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\MarketplaceOps\App\DTOs\OperationsContext;

interface OperationsQueueRepositoryInterface
{
    public function queue(OperationsContext $context, string $key, int $perPage = 15): LengthAwarePaginator;

    public function pendingProjectionCount(OperationsContext $context): int;
}
