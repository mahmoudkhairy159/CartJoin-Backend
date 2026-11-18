<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Modules\Order\App\Models\Order;

interface FulfillmentPaymentPolicyInterface
{
    /** Payment owns release eligibility; physical delivery never collects money. */
    public function mayRelease(Order $order): bool;
}
