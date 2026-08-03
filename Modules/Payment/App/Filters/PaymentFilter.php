<?php

declare(strict_types=1);

namespace Modules\Payment\App\Filters;

use EloquentFilter\ModelFilter;

class PaymentFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('provider', "%$search%")
                ->orWhereLike('provider_transaction_id', "%$search%");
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

    public function orderId($id)
    {
        return $this->where('order_id', $id);
    }

    /**
     * Ownership runs through the order — a payment row carries no user_id.
     */
    public function userId($id)
    {
        return $this->whereHas('order', fn ($query) => $query->where('user_id', $id));
    }

    public function paymentIntentId($id)
    {
        return $this->where('payment_intent_id', $id);
    }

    public function provider($provider)
    {
        return $this->where('provider', $provider);
    }

    public function currencyId($id)
    {
        return $this->where('currency_id', $id);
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
