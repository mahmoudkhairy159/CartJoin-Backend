<?php

declare(strict_types=1);

namespace Modules\Maintenance\App\Imports;

use Illuminate\Contracts\Queue\ShouldQueue;
use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithProgressBar;
use Modules\Maintenance\App\Imports\Concerns\ProcessesServiceCenterImportRows;

class ServiceCentersImport implements ShouldQueue, ToCollection, WithBatchInserts, WithChunkReading, WithHeadingRow, WithProgressBar
{
    use Importable;
    use ProcessesServiceCenterImportRows;

    public function __construct(
        private readonly int $chunkSize = 500,
        private readonly bool $override = true,
    ) {}

    protected function isDryRun(): bool
    {
        return false;
    }

    public function batchSize(): int
    {
        return max(1, (int) ($this->chunkSize / 2));
    }
}
