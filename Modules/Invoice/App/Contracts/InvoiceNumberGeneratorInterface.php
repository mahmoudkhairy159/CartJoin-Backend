<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Contracts;

interface InvoiceNumberGeneratorInterface
{
    /**
     * Allocate the next gapless, human-readable number for the given
     * tenant/series pair, scoped to whatever `period` the tenant's
     * `InvoiceSetting.numbering_reset` policy computes for "now".
     *
     * Implementations MUST allocate via a row-locked counter (research.md's
     * `SELECT ... FOR UPDATE` pattern) inside their own short transaction —
     * never inside the caller's checkout/payment/refund transaction.
     */
    public function next(int $tenantId, string $series): string;

    /**
     * Read-only sequence integrity report (REQ-078-014): for every
     * `invoice_number_sequences` row — optionally scoped to a single
     * tenant — compares `last_number` against the actual count of
     * documents issued for that `(tenant_id, series, period)` and flags a
     * mismatch (gap or drift) as `gap: true`.
     *
     * @return list<array{tenant_id:int, series:string, period:string, last_number:int, expected_count:int, gap:bool}>
     */
    public function integrityReport(?int $tenantId = null): array;
}
