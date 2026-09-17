<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Filters;

use EloquentFilter\ModelFilter;

/**
 * WalletAdjustmentRequest filter (T029).
 */
final class WalletAdjustmentRequestFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('public_id', "%$search%")
                ->orWhereLike('reason_code', "%$search%")
                ->orWhereLike('note', "%$search%")
                ->orWhereLike('decision_note', "%$search%")
                ->orWhereLike('failure_code', "%$search%")
                ->orWhereHas('walletAccount.user', function ($q) use ($search) {
                    $q->whereLike('name', "%$search%")
                        ->orWhereLike('email', "%$search%")
                        ->orWhereLike('phone', "%$search%");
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

    public function tenantId($id): static
    {
        return $this->where('tenant_id', $id);
    }
}
