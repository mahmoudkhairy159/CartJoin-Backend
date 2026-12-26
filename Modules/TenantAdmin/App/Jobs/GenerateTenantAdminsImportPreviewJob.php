<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use App\Support\ImportPreviewResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Modules\TenantAdmin\App\Contracts\TenantAdminExportJobRepositoryInterface;
use Modules\TenantAdmin\App\Enums\TenantAdminExportJobStatus;
use Modules\TenantAdmin\App\Enums\TenantAdminExportJobType;
use Modules\TenantAdmin\App\Imports\TenantAdminsImportPreview;
use Modules\TenantAdmin\App\Models\TenantAdminExportJob;
use Modules\TenantAdmin\App\Services\TenantStaffPolicy;
use RuntimeException;
use Throwable;

final class GenerateTenantAdminsImportPreviewJob implements RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;

    public int $tries = 2;

    public function __construct(
        public readonly string $publicId,
        private readonly string $filePath,
        private readonly int $chunkSize,
        private readonly ?int $tenantId,
        private readonly bool $override,
    ) {
        $this->onQueue('imports');
    }

    public function handle(): void
    {
        $lock = Cache::lock(self::class.':'.$this->publicId, $this->timeout + 30);
        if (! $lock->get()) {
            return;
        }

        try {
            $this->generate();
        } finally {
            $lock->release();
        }
    }

    private function generate(): void
    {
        $jobs = app(TenantAdminExportJobRepositoryInterface::class);
        $job = DB::transaction(function () use ($jobs): ?TenantAdminExportJob {
            $locked = $jobs->lockRunnable($this->publicId, TenantAdminExportJobType::IMPORT_PREVIEW);
            if ($locked === null) {
                return null;
            }

            $jobs->persist($locked, [
                'status' => TenantAdminExportJobStatus::PROCESSING->value,
                'started_at' => now(),
            ]);

            return $locked;
        });

        if ($job === null) {
            return;
        }

        try {
            $this->authorize($job);
            if (! Storage::disk('local')->exists($this->filePath)) {
                throw new RuntimeException("Import file not found: {$this->filePath}");
            }

            $import = new TenantAdminsImportPreview($this->chunkSize, $this->tenantId, $this->override);
            Excel::import($import, $this->filePath, 'local');
            $this->authorize($job);

            $jobs->persist($job, [
                'status' => TenantAdminExportJobStatus::COMPLETED->value,
                'stats_snapshot' => ImportPreviewResponse::fromImportStats($import->getStats()),
                'completed_at' => now(),
                'expires_at' => now()->addHours((int) config('tenantadmin.export_job_expiry_hours', 24)),
            ]);
        } catch (AuthorizationException) {
            $jobs->persist($job, [
                'status' => TenantAdminExportJobStatus::FAILED->value,
                'failure_code' => 'authorization_changed',
                'error_message' => null,
            ]);
        } catch (Throwable $e) {
            Log::error('Tenant-admin import preview failed.', [
                'public_id' => $job->public_id,
                'exception_type' => $e::class,
            ]);

            throw $e;
        }

        Storage::disk('local')->delete($this->filePath);
    }

    public function failed(Throwable $exception): void
    {
        app(TenantAdminExportJobRepositoryInterface::class)->failRunnable($this->publicId, TenantAdminExportJobType::IMPORT_PREVIEW);

        Storage::disk('local')->delete($this->filePath);
    }

    private function authorize(TenantAdminExportJob $job): void
    {
        if ($job->requester_guard !== 'admin-api' || $job->tenant_id !== $this->tenantId) {
            throw new AuthorizationException;
        }

        app(TenantStaffPolicy::class)->platformActor((int) $job->requester_id, 'tenant-admins.import');
    }
}
