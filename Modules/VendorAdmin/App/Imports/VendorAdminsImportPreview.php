<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Imports;

use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Modules\VendorAdmin\App\Imports\Concerns\ProcessesVendorAdminImportRows;

/**
 * Synchronous dry-run vendor admin import: same validation as
 * {@see VendorAdminsImport}, but no persistence. Used by the
 * validate-import endpoint to preview results.
 */
final class VendorAdminsImportPreview implements ToCollection, WithChunkReading, WithHeadingRow
{
    use Importable;
    use ProcessesVendorAdminImportRows;

    public function __construct(
        protected readonly int $chunkSize = 500,
        protected readonly bool $override = true,
        protected readonly ?int $vendorId = null,
        protected readonly ?int $actorId = null,
        protected readonly ?int $tenantId = null,
    ) {}

    protected function isDryRun(): bool
    {
        return true;
    }

    protected function vendorId(): ?int
    {
        return $this->vendorId;
    }
}
