<?php

declare(strict_types=1);

namespace Modules\Cart\App\Contracts;

interface CohortClaimFactsReadInterface
{
    public function owner(int $tenantId, int $orderId, string $asOf): ?array;
}
