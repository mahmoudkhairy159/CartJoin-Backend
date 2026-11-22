<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Imports;

use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Modules\TenantAdmin\App\Imports\Concerns\ProcessesTenantAdminImportRows;

/**
 * Synchronous dry-run tenant admin import: same validation as {@see TenantAdminsImport}; no persistence.
 */
final class TenantAdminsImportPreview implements ToCollection, WithChunkReading, WithHeadingRow
{
    use Importable;
    use ProcessesTenantAdminImportRows;

    public function __construct(
        private readonly int $chunkSize = 500,
        private readonly ?int $tenantId = null,
        private readonly bool $override = true,
        private readonly ?int $tenantActorId = null,
    ) {}

    protected function isDryRun(): bool
    {
        return true;
    }
}
