<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

interface FulfillmentAssessmentRepositoryInterface
{
    /** Return fresh scoped snapshot/manifest/evidence while retaining store/order locks. */
    public function lockedInput(int $tenantId, int $orderId): array;
}
