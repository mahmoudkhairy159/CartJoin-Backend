<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Filters;

use EloquentFilter\ModelFilter;

/**
 * WalletAdjustmentRequest filter (T029).
 */
final class WalletAdjustmentRequestFilter extends ModelFilter
{
    public function status($status): static
    {
        return $this->where('status', (int) $status);
    }

    public function direction($direction): static
    {
        return $this->where('direction', (int) $direction);
    }

    public function walletAccountId($id): static
    {
        return $this->where('wallet_account_id', (int) $id);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
