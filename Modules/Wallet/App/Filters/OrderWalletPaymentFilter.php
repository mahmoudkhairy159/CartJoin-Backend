<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Filters;

use EloquentFilter\ModelFilter;

/**
 * OrderWalletPayment filter (T029).
 */
final class OrderWalletPaymentFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('public_id', "%$search%")
                ->orWhereLike('idempotency_key', "%$search%")
                ->orWhereLike('correlation_id', "%$search%")
                ->orWhereHas('user', function ($q) use ($search) {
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

    public function tenantId($id): static
    {
        return $this->where('tenant_id', $id);
    }
}
