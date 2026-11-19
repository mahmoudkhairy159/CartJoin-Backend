<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

interface OrderAddressShippingEligibilityInterface
{
    public function assertSameService(int $tenantId, array $original, array $address, array $selection): void;
}
