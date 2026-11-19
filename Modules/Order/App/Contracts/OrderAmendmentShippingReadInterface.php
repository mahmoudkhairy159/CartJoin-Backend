<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Modules\Order\App\Models\Order;

interface OrderAmendmentShippingReadInterface
{
    /** Caller holds the tenant and order mutation locks. */
    public function hasSealedPackingOrActiveBooking(Order $order): bool;
}
