<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

interface EffectiveShippingAddressInterface
{
    /**
     * The latest authorized delivery address or the original shipping snapshot.
     * Caller must have resolved the order's tenant context and authorized access.
     */
    public function forOrder(int $tenantId, int $orderId): ?array;
}
