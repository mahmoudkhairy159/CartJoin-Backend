<?php

declare(strict_types=1);

namespace Modules\Admin\App\Imports;

use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithProgressBar;
use Modules\Admin\App\Imports\Concerns\ProcessesAdminImportRows;

// BUG-001: deliberately NOT implements ShouldQueue. WithChunkReading + ShouldQueue
// makes Excel::import() return a detached queued chunk chain, so ImportAdminsJob
// reads default (zero) stats and reports success before any row runs. Keeping this
// import synchronous means the outer job (already pinned to `imports`) runs the
// whole chunk chain inline within one worker job, mirroring Modules/User/App/Imports/UsersImport.
class AdminsImport implements ToCollection, WithBatchInserts, WithChunkReading, WithHeadingRow, WithProgressBar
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
        return false;
    }

    protected function actorAdminId(): ?int
    {
        return $this->actorAdminId;
    }

    public function batchSize(): int
    {
        return max(1, (int) ($this->chunkSize / 2));
    }
}
