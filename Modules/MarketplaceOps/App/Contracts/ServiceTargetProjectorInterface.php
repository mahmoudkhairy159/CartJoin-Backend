<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Contracts;

use Modules\MarketplaceOps\App\Models\OrderServiceTarget;

interface ServiceTargetProjectorInterface
{
    public function project(int $tenantId, int $orderId): ?OrderServiceTarget;
}
