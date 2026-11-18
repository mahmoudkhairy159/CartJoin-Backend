<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Carbon\CarbonInterface;

interface CartRecoveryPurchaseRepositoryInterface
{
    public function existsSince(int $tenantId, int $userId, CarbonInterface $observedActionAt): bool;
}
