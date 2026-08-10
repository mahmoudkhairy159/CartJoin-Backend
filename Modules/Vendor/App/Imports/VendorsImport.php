<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Imports;

use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithProgressBar;
use Modules\Vendor\App\Imports\Concerns\ProcessesVendorImportRows;

// BUG-001: NOT implements ShouldQueue — see Modules/Admin/App/Imports/AdminsImport
// for the full rationale. Synchronous chunks keep ImportVendorsJob's stats and
// cleanup bound to the actual chunk chain instead of a detached queue.
class VendorsImport implements ToCollection, WithBatchInserts, WithChunkReading, WithHeadingRow, WithProgressBar
{
    use Importable;
    use ProcessesVendorImportRows;

    public function __construct(
        protected readonly int $chunkSize = 500,
        protected readonly bool $override = true,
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
