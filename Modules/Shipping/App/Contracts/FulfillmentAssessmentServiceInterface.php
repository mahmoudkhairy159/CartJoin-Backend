<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

use Modules\Shipping\App\DTOs\FulfillmentAssessment;

interface FulfillmentAssessmentServiceInterface
{
    /** Internal physical-evidence read, within an already resolved tenant context. */
    public function forOrder(int $tenantId, int $orderId): FulfillmentAssessment;
}
