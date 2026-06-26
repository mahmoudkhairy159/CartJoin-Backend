<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Imports;

use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Modules\Tenant\App\Imports\Concerns\ProcessesTenantBranchImportRows;

/**
 * Synchronous dry-run tenant branch import: same validation as {@see TenantBranchesImport}; no persistence.
 */
final class TenantBranchesImportPreview implements ToCollection, WithChunkReading, WithHeadingRow
{
    use Importable;
    use ProcessesTenantBranchImportRows;

    public function __construct(
        private readonly int $chunkSize = 500,
        private readonly bool $override = true,
    ) {}

    protected function isDryRun(): bool
    {
        return true;
    }
}
