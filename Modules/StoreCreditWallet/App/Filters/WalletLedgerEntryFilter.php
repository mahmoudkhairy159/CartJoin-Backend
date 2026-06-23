<?php

declare(strict_types=1);

namespace Modules\StoreCreditWallet\App\Filters;

use EloquentFilter\ModelFilter;

class WalletLedgerEntryFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->whereLike('description', "%$search%");
    }

    public function type($type)
    {
        return $this->where('type', $type);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function walletAccountId($id)
    {
        return $this->where('wallet_account_id', $id);
    }

    public function amountRange($range): static
    {
        if (is_array($range) && count($range) === 2) {
            return $this->whereBetween('amount', $range);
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
