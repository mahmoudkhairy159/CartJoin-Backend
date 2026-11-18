<?php

declare(strict_types=1);

namespace Modules\Review\App\Contracts;

use Carbon\CarbonImmutable;

interface ReviewDeliveryInterface
{
    public function schedule(int $tenantId, int $orderId, ?CarbonImmutable $occurredAt = null): void;

    public function deliver(int $tenantId, int $orderId): void;
}
