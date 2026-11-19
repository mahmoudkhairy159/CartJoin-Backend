<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

interface CohortPurchaseIdentityReadInterface
{
    public function chunk(?int $tenantId, ?int $vendorId, int $afterId, int $limit = 200): array;
}
