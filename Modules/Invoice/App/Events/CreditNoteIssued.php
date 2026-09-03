<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\Invoice\App\Models\CreditNote;

/**
 * Producer-owned integration event published only after a credit note has
 * been persisted (REQ-078-009, REQ-078-010). Consumers (e.g. PDF rendering,
 * notifications) subscribe via queued listeners.
 */
final class CreditNoteIssued
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly CreditNote $creditNote,
    ) {}
}
