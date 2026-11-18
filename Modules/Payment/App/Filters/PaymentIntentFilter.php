<?php

declare(strict_types=1);

namespace Modules\Payment\App\Filters;

use Modules\Payment\App\Enums\PaymentIntentStatusCode;
use EloquentFilter\ModelFilter;

class PaymentIntentFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('provider', "%$search%")
                ->orWhereLike('provider_intent_id', "%$search%")
                ->orWhereHas('order', function ($q) use ($search) {
                    $q->whereLike('order_number', "%$search%");
                })
                ->orWhereHas('invoice', function ($q) use ($search) {
                    $q->whereLike('invoice_number', "%$search%")
                        ->orWhereLike('series', "%$search%");
                })
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function status($status)
    {
        return $this->where('status', PaymentIntentStatusCode::tryFromWire($status)?->value ?? 0);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function orderId($id)
    {
        return $this->where('order_id', $id);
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
