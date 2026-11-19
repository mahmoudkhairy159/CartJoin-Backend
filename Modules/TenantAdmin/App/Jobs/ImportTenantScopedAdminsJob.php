<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Modules\TenantAdmin\App\Imports\TenantAdminsImport;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final class ImportTenantScopedAdminsJob implements ShouldQueue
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
        private readonly ?int $tenantActorId = null,
    ) {
        $this->onQueue('imports');
    }

    public function handle(): void
    {
        if (! Storage::disk('local')->exists($this->filePath)) {
            throw new Exception("Import file not found: {$this->filePath}");
        }

        try {
            if (($this->tenantActorId ?? null) !== null) {
                $actor = TenantAdmin::query()->where('tenant_id', $this->tenantId)
                    ->where('is_active', 1)->where('blocked', 0)->whereNull('deleted_by_user_at')
                    ->with('role')->find($this->tenantActorId);
                if ($actor === null || ! $actor->hasPermission('tenant-admins.import')) {
                    throw new AuthorizationException;
                }
            }

            $import = new TenantAdminsImport(
                $this->chunkSize,
                $this->tenantId,
                $this->override,
                $this->filterRowsByTenantColumn,
            );
            Excel::import($import, $this->filePath, 'local');
            // SEC-002: getStats() is already redacted at the point row errors
            // are captured (ProcessesTenantAdminImportRows::logRowError()/
            // validateRow()), so no plaintext password reaches this log call.
            Log::info('Tenant-admin import completed.', [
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
        Log::error('Tenant-admin import failed permanently.', [
            'job_id' => $this->jobId,
            'tenant_id' => $this->tenantId,
            'error' => $exception->getMessage(),
        ]);
        Storage::disk('local')->delete($this->filePath);
    }
}
