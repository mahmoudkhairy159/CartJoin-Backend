<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

interface FulfillmentProjectionInterface
{
    public function request(int $tenantId, int $orderId): void;

    public function project(int $tenantId, int $orderId): void;
}
