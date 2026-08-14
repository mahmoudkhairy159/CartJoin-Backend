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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Admin\App\Enums\AdminExportJobStatus;
use Modules\Admin\App\Imports\AdminsImportPreview;
use Modules\Admin\App\Models\AdminExportJob;
use RuntimeException;
use Throwable;

/**
 * PERF-001: parses the uploaded workbook for the import dry-run preview on
 * the `imports` queue instead of inside the request.
 */
final class GenerateAdminsImportPreviewJob implements RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;

    public int $tries = 2;

    public function __construct(
        public readonly string $publicId,
        private readonly string $filePath,
        private readonly int $chunkSize,
        private readonly bool $override,
        private readonly ?int $actorAdminId = null,
    ) {
        $this->onQueue((string) config('admin.queues.imports', 'imports'));
    }

    public function handle(): void
    {
        $job = DB::transaction(function (): ?AdminExportJob {
            $locked = AdminExportJob::query()
                ->where('public_id', $this->publicId)
                ->lockForUpdate()
                ->first();

            if ($locked === null || $locked->status->isTerminal()) {
                return null;
            }

            $locked->update(['status' => AdminExportJobStatus::PROCESSING->value, 'started_at' => now()]);

            return $locked;
        });

        if ($job === null) {
            return;
        }

        try {
            if (! Storage::disk('local')->exists($this->filePath)) {
                throw new RuntimeException("Import file not found: {$this->filePath}");
            }

            $import = new AdminsImportPreview($this->chunkSize, $this->override, $this->actorAdminId);
            Excel::import($import, $this->filePath, 'local');

            $job->update([
                'status' => AdminExportJobStatus::COMPLETED->value,
                'stats_snapshot' => ImportPreviewResponse::fromImportStats($import->getStats()),
                'completed_at' => now(),
                'expires_at' => now()->addHours((int) config('admin.export_job_expiry_hours', 24)),
            ]);
        } catch (Throwable $e) {
            $job->update([
                'status' => AdminExportJobStatus::FAILED->value,
                'failure_code' => 'preview_error',
                'error_message' => $e->getMessage(),
            ]);

            Log::error('Admin import preview failed.', [
                'public_id' => $job->public_id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        } finally {
            Storage::disk('local')->delete($this->filePath);
        }
    }

    public function failed(Throwable $exception): void
    {
        AdminExportJob::query()
            ->where('public_id', $this->publicId)
            ->where('status', '!=', AdminExportJobStatus::COMPLETED->value)
            ->update([
                'status' => AdminExportJobStatus::FAILED->value,
                'failure_code' => 'job_failed_permanently',
                'error_message' => $exception->getMessage(),
            ]);

        Storage::disk('local')->delete($this->filePath);
    }
}
