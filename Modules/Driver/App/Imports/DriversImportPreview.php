<?php

declare(strict_types=1);

namespace Modules\Driver\App\Imports;

use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Modules\Driver\App\Imports\Concerns\ProcessesDriverImportRows;

/**
 * Synchronous dry-run driver import: same validation as {@see DriversImport}, no persistence.
 */
final class DriversImportPreview implements ToCollection, WithChunkReading, WithHeadingRow
{
    use Importable;
    use ProcessesDriverImportRows;

    public function __construct(
        private readonly int $chunkSize = 500,
        private readonly bool $override = true,
    ) {}

    protected function isDryRun(): bool
    {
        return true;
    }
}
