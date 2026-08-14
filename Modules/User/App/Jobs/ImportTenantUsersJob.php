<?php

declare(strict_types=1);

namespace Modules\User\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Modules\User\App\Imports\UsersImport;

final class ImportTenantUsersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public int $timeout = 900;

    public int $tries = 2;

    public function __construct(
        private readonly string $filePath,
        private readonly int $chunkSize,
        private readonly ?string $jobId,
        public readonly int $tenantId,
        private readonly bool $override = true,
        private readonly bool $filterRowsByTenantColumn = false,
    ) {
        $this->onQueue('imports');
    }

    public function handle(): void
    {
        if (! Storage::disk('local')->exists($this->filePath)) {
            throw new Exception("Import file not found: {$this->filePath}");
        }

        try {
            $import = new UsersImport(
                $this->chunkSize,
                $this->tenantId,
                $this->override,
                $this->filterRowsByTenantColumn,
            );
            Excel::import($import, $this->filePath, 'local');
            Log::info('Tenant user import completed.', [
                'job_id' => $this->jobId,
                'tenant_id' => $this->tenantId,
                'stats' => $import->getStats(),
            ]);
        } finally {
            Storage::disk('local')->delete($this->filePath);
        }
    }

    public function failed(Exception $exception): void
    {
        Log::error('Tenant user import failed permanently.', [
            'job_id' => $this->jobId,
            'tenant_id' => $this->tenantId,
            'error' => $exception->getMessage(),
        ]);
        Storage::disk('local')->delete($this->filePath);
    }
}
