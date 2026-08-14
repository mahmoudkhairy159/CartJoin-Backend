<?php

declare(strict_types=1);

namespace Modules\Admin\App\Imports;

use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Modules\Admin\App\Imports\Concerns\ProcessesAdminImportRows;

/**
 * Synchronous dry-run admin import: same validation as {@see AdminsImport}; no persistence.
 */
final class AdminsImportPreview implements ToCollection, WithChunkReading, WithHeadingRow
{
    use Importable;
    use ProcessesAdminImportRows;

    public function __construct(
        private readonly int $chunkSize = 500,
        private readonly bool $override = true,
        private readonly ?int $actorAdminId = null,
    ) {}

    protected function isDryRun(): bool
    {
        return true;
    }

    protected function actorAdminId(): ?int
    {
        return $this->actorAdminId;
    }
}
