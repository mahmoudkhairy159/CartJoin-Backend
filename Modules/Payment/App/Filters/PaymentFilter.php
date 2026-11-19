<?php

declare(strict_types=1);

namespace Modules\Payment\App\Filters;

use EloquentFilter\ModelFilter;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Payment\App\Repositories\Queries\OrderPaymentQuery;

class PaymentFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('provider', "%$search%")
                ->orWhereLike('provider_transaction_id', "%$search%")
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
        return $this->where('status', PaymentStatusCode::tryFromWire($status)?->value ?? 0);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function orderId($id): static
    {
        $orderId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($orderId === false) {
            return $this->whereRaw('1 = 0');
        }

        OrderPaymentQuery::restrict($this->query, $orderId);

        return $this;
    }

    public function invoiceId($id)
    {
        return $this->where('invoice_id', $id);
    }

    public function paymentId($id)
    {
        return $this->where('payments.id', filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0);
    }

    /**
     * Ownership runs through the target — a payment row carries no user_id.
     * A legacy payment owns a single order; a checkout-originated payment
     * (079-multi-vendor-checkout) owns an umbrella invoice and leaves
     * `order_id` null, so both `order.user_id` and `invoice.user_id` are
     * accepted (grouped so the OR never leaks past this predicate).
     */
    public function userId($id)
    {
        return $this->where(function ($query) use ($id): void {
            $query->whereHas('order', fn ($order) => $order->where('user_id', $id))
                ->orWhereHas('invoice', fn ($invoice) => $invoice->where('user_id', $id));
        });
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
