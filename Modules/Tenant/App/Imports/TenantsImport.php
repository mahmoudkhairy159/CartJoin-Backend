<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Imports;

use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithProgressBar;
use Modules\Tenant\App\Imports\Concerns\ProcessesTenantImportRows;

// BUG-001: NOT implements ShouldQueue — see Modules/Admin/App/Imports/AdminsImport
// for the full rationale. Synchronous chunks keep ImportTenantsJob's stats/cleanup
// bound to the actual chunk chain instead of a detached queue.
class TenantsImport implements ToCollection, WithBatchInserts, WithChunkReading, WithHeadingRow, WithProgressBar
{
    use Importable;
    use ProcessesTenantImportRows;

    public function __construct(
        private readonly int $chunkSize = 500,
        private readonly bool $override = true,
    ) {}

    protected function isDryRun(): bool
    {
        return false;
    }

    public function batchSize(): int
    {
        return max(1, (int) ($this->chunkSize / 2));
    }
}
