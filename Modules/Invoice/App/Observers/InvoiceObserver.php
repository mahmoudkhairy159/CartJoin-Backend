<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Observers;

use DomainException;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;

/**
 * BE-2 item 5: once an invoice carries a legal number it is a frozen tax
 * document. Any `updating` change outside the allow-list throws; deleting a
 * numbered invoice throws outright (corrections are credit notes).
 *
 * Allow-list: lifecycle bookkeeping only —
 *  - `status`, `paid_at`: payment/credit/cancel transitions;
 *  - `amount_paid` / `amount_credited` / `amount_due`: ledger recomputes;
 *  - `pdf_path`: render + invalidation;
 *  - `cancel_reason` / `cancelled_by_type` / `cancelled_by_id` /
 *    `cancelled_at`: the cancellation record;
 *  - `due_at`: only while `finalize()` runs (original status DRAFT);
 *  - `updated_at`: the timestamp itself;
 *  - while the save is the DRAFT → ISSUED finalisation itself, the columns
 *    `finalize()` writes (number, sequence metadata, issued_at, snapshots).
 */
class InvoiceObserver
{
    /** Columns `finalize()` writes in the same save that issues the number. */
    private const FINALIZE_COLUMNS = [
        'invoice_number',
        'series',
        'sequence_series',
        'sequence_period',
        'sequence_ordinal',
        'sequence_policy_version',
        'issued_at',
        'billing_snapshot',
        'issuer_snapshot',
    ];

    private const ALWAYS_ALLOWED = [
        'status',
        'paid_at',
        'amount_paid',
        'amount_credited',
        'amount_due',
        'pdf_path',
        'cancel_reason',
        'cancelled_by_type',
        'cancelled_by_id',
        'cancelled_at',
        'due_at',
        'updated_at',
    ];

    public function updating(Invoice $invoice): void
    {
        if ($invoice->getOriginal('invoice_number') === null) {
            return; // A numberless draft may still be shaped (finalize).
        }

        $allowed = self::ALWAYS_ALLOWED;

        // `due_at` is assignable only during finalize's own save (the draft
        // → ISSUED transition); `finalize`'s other columns likewise.
        if ($invoice->getOriginal('status') === InvoiceStatus::DRAFT) {
            $allowed = [...$allowed, ...self::FINALIZE_COLUMNS];
        }

        $forbidden = array_diff(array_keys($invoice->getDirty()), $allowed);

        if ($forbidden !== []) {
            throw new DomainException(sprintf(
                'Invoice %s is finalised (numbered); columns [%s] are immutable.',
                (string) $invoice->getOriginal('invoice_number'),
                implode(', ', $forbidden),
            ));
        }
    }

    public function deleting(Invoice $invoice): void
    {
        if ($invoice->invoice_number !== null) {
            throw new DomainException('A finalised (numbered) invoice cannot be deleted — corrections are credit notes.');
        }
    }
}
