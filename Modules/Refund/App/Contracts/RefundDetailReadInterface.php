<?php

declare(strict_types=1);

namespace Modules\Refund\App\Contracts;

use Modules\Refund\App\Models\Refund;

interface RefundDetailReadInterface
{
    public function tenantDetail(Refund $refund): Refund;

    /**
     * @param  list<Refund>  $refunds
     * @return list<Refund>
     */
    public function createdForOrder(int $orderId, array $refunds): array;
}
