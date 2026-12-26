<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use App\Support\ImportPreviewResponse;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Modules\BaseModule\App\Jobs\Concerns\ProcessesSpreadsheetRequests;
use Modules\Tenant\App\Enums\TenantExportJobStatus;
use Modules\Tenant\App\Enums\TenantExportJobType;
use Modules\Tenant\App\Imports\TenantsImportPreview;
use Modules\Tenant\App\Models\TenantExportJob;
use RuntimeException;
use Throwable;

/**
 * PERF-001: parses the uploaded workbook for the import dry-run preview on
 * the `imports` queue instead of inside the request.
 */
final class GenerateTenantsImportPreviewJob implements RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, ProcessesSpreadsheetRequests, Queueable, SerializesModels;

    public int $timeout = 900;

    public int $tries = 2;

    public function __construct(
        public readonly string $publicId,
        private readonly string $filePath,
        private readonly int $chunkSize,
        private readonly bool $override,
    ) {
        $this->onQueue((string) config('tenant.queues.imports', 'imports'));
    }

    private function generate(): void
    {
        $job = $this->claimSpreadsheet(TenantExportJob::class, TenantExportJobType::IMPORT_PREVIEW, TenantExportJobStatus::PROCESSING);

        if ($job === null) {
            return;
        }

        try {
            $this->requireAdminPermission($job->requester_id, 'tenants.import');
            if (! Storage::disk('local')->exists($this->filePath)) {
                throw new RuntimeException("Import file not found: {$this->filePath}");
            }

            $import = new TenantsImportPreview($this->chunkSize, $this->override);
            Excel::import($import, $this->filePath, 'local');

            $this->recordProgress($job, [
                'status' => TenantExportJobStatus::COMPLETED->value,
                'stats_snapshot' => ImportPreviewResponse::fromImportStats($import->getStats()),
                'completed_at' => now(),
                'expires_at' => now()->addHours((int) config('tenant.export_job_expiry_hours', 24)),
            ]);
        } catch (Throwable $e) {
            Log::error('Tenant import preview failed.', [
                'public_id' => $job->public_id,
                'exception_type' => $e::class,
            ]);

            throw $e;
        }

        Storage::disk('local')->delete($this->filePath);
    }

    public function failed(Throwable $exception): void
    {
        $failed = TenantExportJob::query()
            ->where('public_id', $this->publicId)->where('type', TenantExportJobType::IMPORT_PREVIEW)
            ->whereIn('status', [TenantExportJobStatus::QUEUED->value, TenantExportJobStatus::PROCESSING->value])
            ->update([
                'status' => TenantExportJobStatus::FAILED->value,
                'failure_code' => 'job_failed_permanently',
                'error_message' => null,
            ]);

        if ($failed) {
            Storage::disk('local')->delete($this->filePath);
        }
    }
}
