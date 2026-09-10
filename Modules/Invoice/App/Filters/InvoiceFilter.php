<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Filters;

use EloquentFilter\ModelFilter;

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
