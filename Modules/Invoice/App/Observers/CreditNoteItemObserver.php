<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Observers;

use DomainException;
use Modules\Invoice\App\Models\CreditNoteItem;

/**
 * BE-2 item 5: credit-note lines are immutable after creation, like the
 * credit note itself.
 */
class CreditNoteItemObserver
{
    public function updating(CreditNoteItem $item): void
    {
        throw new DomainException('Credit note items are immutable after creation.');
    }

    public function deleting(CreditNoteItem $item): void
    {
        throw new DomainException('Credit note items cannot be deleted.');
    }
}
