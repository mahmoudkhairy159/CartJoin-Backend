<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Contracts;

use Modules\Invoice\App\DTOs\InvoiceNumberAllocation;
use Modules\Invoice\App\Enums\InvoiceSeries;

interface InvoiceNumberGeneratorInterface
{
    /**
     * Returns a formatted number inside the caller's document transaction.
     * Call allocate() when the issuance also needs structured metadata.
     */
    public function next(int $tenantId, string $series): string;

    public function allocate(int $tenantId, InvoiceSeries $series): InvoiceNumberAllocation;

    /**
     * Read the latest completed integrity snapshots for the union of saved
     * counters and identifiable issued documents, optionally for one tenant.
     *
     * @return list<array{tenant_id:int, series:string, period:string, last_number:int, expected_count:int, gap:bool}>
     */
    public function integrityReport(?int $tenantId = null): array;
}
