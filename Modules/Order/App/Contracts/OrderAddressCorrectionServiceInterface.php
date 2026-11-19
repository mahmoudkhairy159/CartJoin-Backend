<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Modules\Order\App\Models\OrderAddressCorrection;

interface OrderAddressCorrectionServiceInterface
{
    public function history(int $tenantId, int $orderId): array;

    public function correct(int $tenantId, int $orderId, int $actorId, array $command): OrderAddressCorrection;
}
