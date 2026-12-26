<?php

declare(strict_types=1);

namespace Modules\Admin\App\Jobs;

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
use Modules\Admin\App\Enums\AdminExportJobStatus;
use Modules\Admin\App\Enums\AdminExportJobType;
use Modules\Admin\App\Imports\AdminsImportPreview;
use Modules\Admin\App\Models\AdminExportJob;
use Modules\BaseModule\App\Jobs\Concerns\ProcessesSpreadsheetRequests;
use RuntimeException;
use Throwable;

/**
 * PERF-001: parses the uploaded workbook for the import dry-run preview on
 * the `imports` queue instead of inside the request.
 */
final class GenerateAdminsImportPreviewJob implements RunsWithoutTenancy, ShouldQueue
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
        $this->onQueue((string) config('admin.queues.imports', 'imports'));
    }

    private function generate(): void
    {
        $job = $this->claimSpreadsheet(AdminExportJob::class, AdminExportJobType::IMPORT_PREVIEW, AdminExportJobStatus::PROCESSING);

        if ($job === null) {
            return;
        }

        try {
            $this->requireAdminPermission($job->requester_id, 'admins.import');
            if (! Storage::disk('local')->exists($this->filePath)) {
                throw new RuntimeException("Import file not found: {$this->filePath}");
            }

            $import = new AdminsImportPreview($this->chunkSize, $this->override, $job->requester_id);
            Excel::import($import, $this->filePath, 'local');

            $this->recordProgress($job, [
                'status' => AdminExportJobStatus::COMPLETED->value,
                'stats_snapshot' => ImportPreviewResponse::fromImportStats($import->getStats()),
                'completed_at' => now(),
                'expires_at' => now()->addHours((int) config('admin.export_job_expiry_hours', 24)),
            ]);
        } catch (Throwable $e) {
            Log::error('Admin import preview failed.', [
                'public_id' => $job->public_id,
                'exception_type' => $e::class,
            ]);

            throw $e;
        }

        Storage::disk('local')->delete($this->filePath);
    }

    public function failed(Throwable $exception): void
    {
        $failed = AdminExportJob::query()
            ->where('public_id', $this->publicId)->where('type', AdminExportJobType::IMPORT_PREVIEW)
            ->whereIn('status', [AdminExportJobStatus::QUEUED->value, AdminExportJobStatus::PROCESSING->value])
            ->update([
                'status' => AdminExportJobStatus::FAILED->value,
                'failure_code' => 'job_failed_permanently',
                'error_message' => null,
            ]);

        if ($failed) {
            Storage::disk('local')->delete($this->filePath);
        }
    }
}
