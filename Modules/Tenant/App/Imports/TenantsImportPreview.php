<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Imports;

use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Modules\Tenant\App\Imports\Concerns\ProcessesTenantImportRows;

/**
 * Synchronous dry-run tenant import: same validation as {@see TenantsImport}; no persistence.
 */
final class TenantsImportPreview implements ToCollection, WithChunkReading, WithHeadingRow
{
    use Importable;
    use ProcessesTenantImportRows;

    public function __construct(
        private readonly int $chunkSize = 500,
        private readonly bool $override = true,
    ) {}

    protected function isDryRun(): bool
    {
        return true;
    }
}
