<?php

declare(strict_types=1);

namespace Modules\User\App\Imports;

use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithProgressBar;
use Modules\User\App\Imports\Concerns\ProcessesUserImportRows;

class UsersImport implements ToCollection, WithBatchInserts, WithChunkReading, WithHeadingRow, WithProgressBar
{
    use Importable;
    use ProcessesUserImportRows;

    public function __construct(
        private readonly int $chunkSize = 500,
        private readonly ?int $tenantId = null,
        private readonly bool $override = true,
        private readonly bool $filterRowsByTenantColumn = false,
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
