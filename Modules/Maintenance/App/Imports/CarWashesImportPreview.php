<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\Imports;

use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Modules\Maintenance\App\Imports\Concerns\ProcessesCarWashImportRows;

/**
 * Synchronous dry-run car wash import: same validation as {@see CarWashesImport}, no persistence.
 */
final class CarWashesImportPreview implements ToCollection, WithChunkReading, WithHeadingRow
{
    use Importable;
    use ProcessesCarWashImportRows;

    public function __construct(
        private readonly int $chunkSize = 500,
        private readonly bool $override = true,
    ) {}

    protected function isDryRun(): bool
    {
        return true;
    }
}
