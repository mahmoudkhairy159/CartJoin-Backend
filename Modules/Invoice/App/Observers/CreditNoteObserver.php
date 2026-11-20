<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Observers;

use DomainException;
use Modules\Invoice\App\Models\CreditNote;

/**
 * BE-2 item 5: credit notes are immutable after creation — they are the
 * correction document itself. Only `pdf_path` (render) and `updated_at`
 * (the timestamp) may ever change; deletion throws.
 */
class CreditNoteObserver
{
    public function updating(CreditNote $creditNote): void
    {
        $forbidden = array_diff(array_keys($creditNote->getDirty()), ['pdf_path', 'updated_at']);

        if ($forbidden !== []) {
            throw new DomainException('A credit note is immutable after creation.');
        }
    }

    public function deleting(CreditNote $creditNote): void
    {
        throw new DomainException('A credit note cannot be deleted.');
    }
}
