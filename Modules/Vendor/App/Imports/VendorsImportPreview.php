<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Imports;

use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Modules\Vendor\App\Imports\Concerns\ProcessesVendorImportRows;

/**
 * Synchronous dry-run vendor import: same validation as {@see VendorsImport},
 * but no persistence. Used by the validate-import endpoint to preview results.
 */
final class VendorsImportPreview implements ToCollection, WithChunkReading, WithHeadingRow
{
    use Importable;
    use ProcessesVendorImportRows;

    public function __construct(
        protected readonly int $chunkSize = 500,
        protected readonly bool $override = true,
    ) {}

    protected function isDryRun(): bool
    {
        return true;
    }
}
