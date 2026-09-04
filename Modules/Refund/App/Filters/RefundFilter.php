<?php

declare(strict_types=1);

namespace Modules\Refund\App\Filters;

use EloquentFilter\ModelFilter;

class RefundFilter extends ModelFilter
{
    public $relations = [];

    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('provider_refund_id', "%$search%")
                ->orWhereLike('reason', "%$search%")
                ->orWhereLike('failure_reason', "%$search%")
                ->orWhereHas('order', function ($q) use ($search) {
                    $q->whereLike('order_number', "%$search%");
                })
                ->orWhereHas('payment', function ($q) use ($search) {
                    $q->whereLike('provider', "%$search%")
                        ->orWhereLike('provider_transaction_id', "%$search%");
                })
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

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
