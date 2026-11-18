<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Carbon\CarbonInterface;

/** A conservative suppression signal, never campaign conversion attribution. */
interface CartRecoveryPurchaseReadInterface
{
    public function hasAfter(int $tenantId, int $userId, CarbonInterface $observedActionAt): bool;
}
