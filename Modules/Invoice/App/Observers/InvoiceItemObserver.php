<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Observers;

use DomainException;
use Modules\Invoice\App\Models\InvoiceItem;

/**
 * BE-2 item 5: the line items of a finalised (numbered) invoice are part of
 * the frozen legal document — they can never be updated or deleted.
 * Corrections are credit notes.
 */
class InvoiceItemObserver
{
    public function updating(InvoiceItem $item): void
    {
        if ($this->parentIsFinalized($item)) {
            throw new DomainException('Items of a finalised (numbered) invoice are immutable.');
        }
    }

    public function deleting(InvoiceItem $item): void
    {
        if ($this->parentIsFinalized($item)) {
            throw new DomainException('Items of a finalised (numbered) invoice cannot be deleted.');
        }
    }

    private function parentIsFinalized(InvoiceItem $item): bool
    {
        if (! $item->invoice_id) {
            return false;
        }

        return (bool) $item->invoice()->getQuery()
            ->whereNotNull('invoice_number')
            ->exists();
    }
}
