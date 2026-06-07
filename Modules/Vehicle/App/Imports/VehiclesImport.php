<?php

declare(strict_types=1);

namespace Modules\Vehicle\App\Imports;

use Illuminate\Contracts\Queue\ShouldQueue;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithProgressBar;
use Modules\Vehicle\App\Imports\Concerns\ProcessesVehicleImportRows;

class VehiclesImport implements ShouldQueue, ToCollection, WithBatchInserts, WithChunkReading, WithHeadingRow, WithProgressBar
{
    use ProcessesVehicleImportRows;

    public function __construct(
        private readonly int $chunkSize = 500,
        private readonly ?int $createdBy = null,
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
