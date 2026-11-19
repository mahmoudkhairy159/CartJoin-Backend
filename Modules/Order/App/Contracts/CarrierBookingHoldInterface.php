<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

interface CarrierBookingHoldInterface
{
    public function forOrder(int $tenantId, int $orderId): bool;
}
