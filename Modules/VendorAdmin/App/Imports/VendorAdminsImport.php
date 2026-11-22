<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Imports;

use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithProgressBar;
use Modules\VendorAdmin\App\Imports\Concerns\ProcessesVendorAdminImportRows;

// BUG-001: NOT implements ShouldQueue — see Modules/Admin/App/Imports/AdminsImport
// for the full rationale. Synchronous chunks keep ImportVendorAdminsJob's stats
// and cleanup bound to the actual chunk chain instead of a detached queue.
class VendorAdminsImport implements ToCollection, WithBatchInserts, WithChunkReading, WithHeadingRow, WithProgressBar
{
    use Importable;
    use ProcessesVendorAdminImportRows;

    public function __construct(
        protected readonly int $chunkSize = 500,
        protected readonly bool $override = true,
        protected readonly ?int $vendorId = null,
        protected readonly ?int $actorId = null,
        protected readonly ?int $tenantId = null,
    ) {}

    protected function isDryRun(): bool
    {
        return false;
    }

    protected function vendorId(): ?int
    {
        return $this->vendorId;
    }

    public function batchSize(): int
    {
        return max(1, (int) ($this->chunkSize / 2));
    }
}
