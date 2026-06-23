<?php

declare(strict_types=1);

namespace Modules\StoreCreditWallet\App\Filters;

use EloquentFilter\ModelFilter;

class WalletAccountFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->whereHas('user', function ($q) use ($search) {
            $q->whereLike('name', "%$search%")
                ->orWhereLike('email', "%$search%")
                ->orWhereLike('phone', "%$search%");
        });
    }

    public function status($status)
    {
        return $this->where('status', $status);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function userId($id)
    {
        return $this->where('user_id', $id);
    }

    public function currencyId($id)
    {
        return $this->where('currency_id', $id);
    }

    public function balanceRange($range): static
    {
        if (is_array($range) && count($range) === 2) {
            return $this->whereBetween('balance', $range);
        }

        return $this;
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
