<?php

declare(strict_types=1);

namespace Modules\Refund\App\Contracts;

use Modules\Refund\App\Models\Refund;

interface RefundDetailRepositoryInterface
{
    public function loadTenantDetails(Refund $refund): Refund;

    /**
     * @param  list<Refund>  $refunds
     * @return list<Refund>
     */
    public function loadOrderItems(int $tenantId, int $orderId, array $refunds): array;
}
