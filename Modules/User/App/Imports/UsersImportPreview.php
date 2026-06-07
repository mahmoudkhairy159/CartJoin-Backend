<?php

declare(strict_types=1);

namespace Modules\User\App\Imports;

use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Modules\User\App\Imports\Concerns\ProcessesUserImportRows;

/**
 * Synchronous dry-run user import: same validation as {@see UsersImport}; no persistence.
 */
final class UsersImportPreview implements ToCollection, WithChunkReading, WithHeadingRow
{
    use Importable;
    use ProcessesUserImportRows;

    public function __construct(
        private readonly int $chunkSize = 500,
        private readonly ?int $tenantId = null,
        private readonly bool $override = true,
    ) {}

    protected function isDryRun(): bool
    {
        return true;
    }
}
