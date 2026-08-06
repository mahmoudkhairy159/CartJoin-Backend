<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Filters;

use EloquentFilter\ModelFilter;

/**
 * WalletReconciliationCase filter (T029).
 */
final class WalletReconciliationCaseFilter extends ModelFilter
{
    public function status($status): static
    {
        return $this->where('status', (int) $status);
    }

    public function caseType($type): static
    {
        return $this->where('case_type', (int) $type);
    }

    public function severity($severity): static
    {
        return $this->where('severity', (int) $severity);
    }

    public function walletAccountId($id): static
    {
        return $this->where('wallet_account_id', (int) $id);
    }
}
