<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Contracts;

use Modules\Loyalty\App\DTOs\AwardResult;
use Modules\Loyalty\App\DTOs\DeliveredOrderData;

/**
 * Producer-owned contract consumed by Order listeners. Awards purchase points
 * idempotently per delivered order item under an explicit tenant.
 */
interface LoyaltyEarningInterface
{
    public function awardDeliveredItems(DeliveredOrderData $data): AwardResult;
}
