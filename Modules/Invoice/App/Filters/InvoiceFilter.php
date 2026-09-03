<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Filters;

use EloquentFilter\ModelFilter;

class InvoiceFilter extends ModelFilter
{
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
