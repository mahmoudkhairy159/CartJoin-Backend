<?php

declare(strict_types=1);

namespace Modules\Vehicle\App\Imports;

use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Modules\Vehicle\App\Imports\Concerns\ProcessesVehicleImportRows;

/**
 * Synchronous dry-run vehicle import: same validation as {@see VehiclesImport}; no persistence.
 */
final class VehiclesImportPreview implements ToCollection, WithChunkReading, WithHeadingRow
{
    use ProcessesVehicleImportRows;

    public function __construct(
        private readonly int $chunkSize = 500,
        private readonly ?int $createdBy = null,
        private readonly bool $override = true,
    ) {}

    protected function isDryRun(): bool
    {
        return true;
    }
}
