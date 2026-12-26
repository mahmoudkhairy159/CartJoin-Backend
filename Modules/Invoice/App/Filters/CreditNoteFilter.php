<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Filters;

use App\Support\ListDateRange;
use EloquentFilter\ModelFilter;

class CreditNoteFilter extends ModelFilter
{
    public $relations = [];

    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('credit_note_number', "%$search%")
                ->orWhereLike('pdf_path', "%$search%")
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

    public function invoiceId($invoiceId)
    {
        return $this->where('invoice_id', (int) $invoiceId);
    }

    public function refundId($refundId): static
    {
        return $this->where('credit_notes.refund_id', filter_var($refundId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0);
    }

    public function orderId($orderId): static
    {
        $id = filter_var($orderId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;

        return $this->whereExists(fn ($query) => $query->selectRaw('1')->from('refunds')
            ->whereColumn('refunds.id', 'credit_notes.refund_id')
            ->whereColumn('refunds.tenant_id', 'credit_notes.tenant_id')->where('refunds.order_id', $id));
    }

    public function issuedAtFrom($date)
    {
        return $this->where('issued_at', '>=', $date);
    }

    public function issuedAtTo(string $date): static
    {
        ListDateRange::through($this, $date, 'credit_notes.issued_at');

        return $this;
    }

    public function tenantId($tenantId)
    {
        return $this->where('tenant_id', (int) $tenantId);
    }
}
