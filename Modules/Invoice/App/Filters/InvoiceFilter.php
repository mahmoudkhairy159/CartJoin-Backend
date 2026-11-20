<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Filters;

use EloquentFilter\ModelFilter;
use Illuminate\Database\Eloquent\Builder;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\ShippingStatusCode;

class InvoiceFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('invoice_number', "%$search%")
                ->orWhereLike('series', "%$search%")
                ->orWhereLike('idempotency_key', "%$search%")
                ->orWhereHas('user', function ($q) use ($search) {
                    $q->whereLike('name', "%$search%")
                        ->orWhereLike('email', "%$search%")
                        ->orWhereLike('phone', "%$search%");
                })
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                })
                ->orWhereHas('orders', function ($q) use ($search) {
                    $q->whereLike('order_number', "%$search%");
                });
        });
    }

    /**
     * BE-2 item 8 (audit M8): the VENDOR surface's free-text search. Matches
     * ONLY the invoice number and child-order numbers — never buyer email,
     * phone or name. The vendor list is a PII oracle otherwise: a vendor
     * could probe `?search=jane@x.com` to confirm a buyer's email or phone
     * through result presence even though the resource redacts the fields.
     */
    public function vendorSearch($search): static
    {
        $pattern = '%'.$search.'%';

        return $this->where(function ($query) use ($pattern): void {
            $query->whereLike('invoice_number', $pattern)
                ->orWhereHas('orders', fn (Builder $orders) => $this->sameTenantOrder($orders)
                    ->whereLike('order_number', $pattern));
        });
    }

    public function purchaseSearch(string $search): static
    {
        $pattern = '%'.$search.'%';

        return $this->where(function ($query) use ($pattern): void {
            $query->whereLike('invoice_number', $pattern)
                ->orWhereHas('orders', function (Builder $orders) use ($pattern): void {
                    $this->sameTenantOrder($orders)->where(function (Builder $match) use ($pattern): void {
                        $match->whereLike('order_number', $pattern)
                            ->orWhereHas('vendor.translations', fn (Builder $names) => $names->whereLike('name', $pattern));
                    });
                });
        });
    }

    public function orderReference(string $reference): static
    {
        return $this->whereHas('orders', fn (Builder $orders) => $this->sameTenantOrder($orders)
            ->where('order_number', $reference));
    }

    public function orderId($orderId): static
    {
        return $this->whereHas('orders', fn (Builder $orders) => $this->sameTenantOrder($orders)
            ->where('orders.id', $orderId));
    }

    public function orderState(string $state): static
    {
        return $this->where(function ($query) use ($state): void {
            $query->whereHas('orders', function (Builder $orders) use ($state): void {
                $this->sameTenantOrder($orders);

                match ($state) {
                    'open' => $orders->whereNotIn('status', [
                        OrderStatusCode::DELIVERED->value,
                        OrderStatusCode::CANCELLED->value,
                        OrderStatusCode::REFUNDED->value,
                    ]),
                    'delivered' => $orders->where('status', OrderStatusCode::DELIVERED->value),
                    'cancelled' => $orders->where('status', OrderStatusCode::CANCELLED->value),
                    'returnable' => $orders
                        ->whereNotIn('status', [OrderStatusCode::CANCELLED->value, OrderStatusCode::REFUNDED->value])
                        ->where(fn (Builder $candidates) => $candidates
                            ->where('status', OrderStatusCode::DELIVERED->value)
                            ->orWhereIn('shipping_status', [ShippingStatusCode::SHIPPED->value, ShippingStatusCode::DELIVERED->value])),
                    default => null,
                };
            });

            if ($state === 'cancelled') {
                $query->orWhere('status', InvoiceStatus::CANCELLED->value);
            } elseif ($state === 'open') {
                $query->orWhere(fn (Builder $invoiceOnly) => $invoiceOnly->whereDoesntHave('orders')
                    ->whereIn('status', [InvoiceStatus::ISSUED->value, InvoiceStatus::PARTIALLY_PAID->value]));
            }
        });
    }

    private function sameTenantOrder(Builder $orders): Builder
    {
        return $orders->whereColumn('orders.tenant_id', 'invoices.tenant_id');
    }

    /**
     * Owning-tenant narrowing for the platform-admin oversight list — the
     * same `?tenantId=` every other cross-tenant list accepts.
     */
    public function tenantId($tenantId): static
    {
        return $this->where('tenant_id', $tenantId);
    }

    public function status($status): static
    {
        return $this->where('status', $status);
    }

    public function invoiceableType($type): static
    {
        return $this->where('invoiceable_type', $type);
    }

    public function issuedAtRange($range): static
    {
        if (is_array($range) && count($range) === 2) {
            return $this->whereBetween('issued_at', $range);
        }

        return $this;
    }
}
