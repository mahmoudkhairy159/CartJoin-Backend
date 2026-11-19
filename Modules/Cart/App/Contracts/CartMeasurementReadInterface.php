<?php

declare(strict_types=1);

namespace Modules\Cart\App\Contracts;

interface CartMeasurementReadInterface
{
    /** Read only: never creates a cart, recalculates totals, or changes a tender. */
    public function snapshot(int $userId, int $tenantId): ?array;
}
