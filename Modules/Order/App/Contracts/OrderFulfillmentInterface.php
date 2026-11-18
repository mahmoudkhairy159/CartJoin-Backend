<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Modules\Order\App\DTOs\PhysicalFulfillmentData;
use Modules\Order\App\Models\OrderFulfillmentReceipt;

interface OrderFulfillmentInterface
{
    /** Internal producer port. Caller retains its evidence locks in the same outer transaction. */
    public function apply(PhysicalFulfillmentData $proof): ?OrderFulfillmentReceipt;
}
