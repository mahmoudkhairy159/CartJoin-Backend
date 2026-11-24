<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use App\Support\ImportPreviewResponse;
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
use Modules\TenantAdmin\App\Enums\TenantAdminExportJobStatus;
use Modules\TenantAdmin\App\Imports\TenantAdminsImportPreview;
use Modules\TenantAdmin\App\Models\TenantAdminExportJob;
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
        $lock = Cache::lock(static::class.':'.$this->publicId, $this->timeout + 30);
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
        $job = DB::transaction(function (): ?TenantAdminExportJob {
            $locked = TenantAdminExportJob::query()
                ->where('public_id', $this->publicId)
                ->lockForUpdate()
                ->first();

            if ($locked === null || $locked->status->isTerminal()) {
                return null;
            }

            $locked->update([
                'status' => TenantAdminExportJobStatus::PROCESSING->value,
                'started_at' => now(),
            ]);

            return $locked;
        });

        if ($job === null) {
            return;
        }

        try {
            if (! Storage::disk('local')->exists($this->filePath)) {
                throw new RuntimeException("Import file not found: {$this->filePath}");
            }

            $import = new TenantAdminsImportPreview($this->chunkSize, $this->tenantId, $this->override);
            Excel::import($import, $this->filePath, 'local');

            $job->update([
                'status' => TenantAdminExportJobStatus::COMPLETED->value,
                'stats_snapshot' => ImportPreviewResponse::fromImportStats($import->getStats()),
                'completed_at' => now(),
                'expires_at' => now()->addHours((int) config('tenantadmin.export_job_expiry_hours', 24)),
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
        TenantAdminExportJob::query()
            ->where('public_id', $this->publicId)
            ->whereIn('status', [TenantAdminExportJobStatus::QUEUED->value, TenantAdminExportJobStatus::PROCESSING->value])
            ->update([
                'status' => TenantAdminExportJobStatus::FAILED->value,
                'failure_code' => 'job_failed_permanently',
                'error_message' => null,
            ]);

        Storage::disk('local')->delete($this->filePath);
    }
}
