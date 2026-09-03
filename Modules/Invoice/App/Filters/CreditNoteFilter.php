<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Filters;

use EloquentFilter\ModelFilter;

class CreditNoteFilter extends ModelFilter
{
    public $relations = [];

    public function invoiceId($invoiceId)
    {
        return $this->where('invoice_id', (int) $invoiceId);
    }

    public function issuedAtFrom($date)
    {
        return $this->where('issued_at', '>=', $date);
    }

    public function issuedAtTo($date)
    {
        return $this->where('issued_at', '<=', $date);
    }

    public function tenantId($tenantId)
    {
        return $this->where('tenant_id', (int) $tenantId);
    }
}
