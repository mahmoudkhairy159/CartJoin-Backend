<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Filters;

use EloquentFilter\ModelFilter;

/**
 * OrderWalletPayment filter (T029).
 */
final class OrderWalletPaymentFilter extends ModelFilter
{
    public function status($status): static
    {
        return $this->where('status', (int) $status);
    }

    public function orderId($id): static
    {
        return $this->where('order_id', (int) $id);
    }

    public function userId($id): static
    {
        return $this->where('user_id', (int) $id);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
