<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Filters;

use EloquentFilter\ModelFilter;
use Modules\Wallet\App\Queries\WalletCustomerScope;

/**
 * WalletReconciliationCase filter (T029).
 */
final class WalletReconciliationCaseFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('public_id', "%$search%")
                ->orWhereLike('deduplication_key', "%$search%")
                ->orWhereLike('resolution_note', "%$search%")
                ->orWhereHas('walletAccount', function ($account) use ($search) {
                    $account->whereColumn('wallet_accounts.tenant_id', 'wallet_reconciliation_cases.tenant_id')
                        ->whereHas('user', WalletCustomerScope::matchingAccount((string) $search, includePhone: true));
                })
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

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

    public function tenantId($id): static
    {
        return $this->where('tenant_id', $id);
    }
}
