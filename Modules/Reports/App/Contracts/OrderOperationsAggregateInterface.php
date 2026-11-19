<?php

declare(strict_types=1);

namespace Modules\Reports\App\Contracts;

interface OrderOperationsAggregateInterface
{
    /** Heavy read only; called exclusively by generation workers with a frozen exclusive UTC cutoff. */
    public function generateAt(?int $tenantId, ?int $vendorId, string $from, string $to, string $asOf): array;
}
