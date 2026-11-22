<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Imports;

use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithProgressBar;
use Modules\TenantAdmin\App\Imports\Concerns\ProcessesTenantAdminImportRows;

class TenantAdminsImport implements ToCollection, WithBatchInserts, WithChunkReading, WithHeadingRow, WithProgressBar
{
    use Importable;
    use ProcessesTenantAdminImportRows;

    public function __construct(
        private readonly int $chunkSize = 500,
        private readonly ?int $tenantId = null,
        private readonly bool $override = true,
        private readonly bool $filterRowsByTenantColumn = false,
        private readonly ?int $tenantActorId = null,
        private readonly ?int $platformActorId = null,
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
