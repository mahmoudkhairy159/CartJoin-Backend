<?php

declare(strict_types=1);

namespace Modules\Vehicle\App\Imports;

use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Modules\Vehicle\App\Imports\Concerns\ProcessesVehicleBrandModelTypeImportRows;

/**
 * Dry-run brand/model/type import: same row logic as {@see VehicleBrandModelTypeImport}; preview still uses
 * {@see \App\Support\ImportDryRunRollbackException} inside the trait to roll back writes after counting stats.
 */
final class VehicleBrandModelTypeImportPreview implements ToCollection, WithChunkReading, WithHeadingRow
{
    use ProcessesVehicleBrandModelTypeImportRows;

    public function __construct(
        private readonly int $chunkSize = 500,
        private readonly bool $override = true,
    ) {}

    protected function isDryRun(): bool
    {
        return true;
    }
}
