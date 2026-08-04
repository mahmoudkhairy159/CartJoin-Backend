<?php

declare(strict_types=1);

namespace Modules\Refund\App\Filters;

use EloquentFilter\ModelFilter;

class RefundFilter extends ModelFilter
{
    public $relations = [];

    public function status($status)
    {
        return $this->where('status', (int) $status);
    }

    public function orderId($orderId)
    {
        return $this->where('order_id', (int) $orderId);
    }

    public function paymentId($paymentId)
    {
        return $this->where('payment_id', (int) $paymentId);
    }

    public function tenantId($tenantId)
    {
        return $this->where('tenant_id', (int) $tenantId);
    }
}
