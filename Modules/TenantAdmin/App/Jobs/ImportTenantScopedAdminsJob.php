<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Exception;
use Modules\Core\App\Contracts\QueueOperationReference;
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
use Modules\TenantAdmin\App\Services\TenantStaffPolicy;
use Throwable;

final class ImportTenantScopedAdminsJob implements QueueOperationReference, ShouldQueue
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
        private readonly ?int $platformActorId = null,
    ) {
        $this->onQueue('imports');
    }

    public function operationReference(): ?string
    {
        return $this->jobId;
    }

    public function handle(): void
    {
        if (! Storage::disk('local')->exists($this->filePath)) {
            throw new Exception("Import file not found: {$this->filePath}");
        }

        if (! $this->filterRowsByTenantColumn) {
            $actor = TenantAdmin::query()->where('tenant_id', $this->tenantId)->eligible()->where('branch_access_restricted', 0)
                ->with('role')->find($this->tenantActorId ?? 0);
            if ($actor === null || ! $actor->hasPermission('tenant-admins.import')) {
                throw new AuthorizationException;
            }
        } else {
            app(TenantStaffPolicy::class)->platformActor($this->platformActorId ?? 0, 'tenant-admins.import');
        }

        $import = new TenantAdminsImport(
            $this->chunkSize,
            $this->tenantId,
            $this->override,
            $this->filterRowsByTenantColumn,
            $this->tenantActorId ?? null,
            $this->platformActorId ?? null,
        );
        Excel::import($import, $this->filePath, 'local');
        Log::info('Tenant-admin import completed.', [
            'job_id' => $this->jobId,
            'tenant_id' => $this->tenantId,
            'stats' => $import->getStats(),
        ]);
        Storage::disk('local')->delete($this->filePath);
    }

    public function failed(Throwable $exception): void
    {
        Log::error('Tenant-admin import failed permanently.', [
            'job_id' => $this->jobId,
            'tenant_id' => $this->tenantId,
            'error' => $exception->getMessage(),
        ]);
        Storage::disk('local')->delete($this->filePath);
    }
}
