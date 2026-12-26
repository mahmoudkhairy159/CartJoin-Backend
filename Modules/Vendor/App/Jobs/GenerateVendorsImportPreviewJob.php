<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Jobs;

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
use Modules\Vendor\App\Enums\VendorExportJobStatus;
use Modules\Vendor\App\Enums\VendorExportJobType;
use Modules\Vendor\App\Imports\VendorsImportPreview;
use Modules\Vendor\App\Models\VendorExportJob;
use RuntimeException;
use Throwable;

/**
 * PERF-001: parses the uploaded workbook for the import dry-run preview on
 * the `imports` queue instead of inside the request.
 */
final class GenerateVendorsImportPreviewJob implements RunsWithoutTenancy, ShouldQueue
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
        $this->onQueue((string) config('vendor.queues.imports', 'imports'));
    }

    private function generate(): void
    {
        $job = $this->claimSpreadsheet(VendorExportJob::class, VendorExportJobType::IMPORT_PREVIEW, VendorExportJobStatus::PROCESSING);

        if ($job === null) {
            return;
        }

        try {
            $this->requireAdminPermission($job->requester_id, 'vendors.import');
            if (! Storage::disk('local')->exists($this->filePath)) {
                throw new RuntimeException("Import file not found: {$this->filePath}");
            }

            $import = new VendorsImportPreview($this->chunkSize, $this->override);
            Excel::import($import, $this->filePath, 'local');

            $this->recordProgress($job, [
                'status' => VendorExportJobStatus::COMPLETED->value,
                'stats_snapshot' => ImportPreviewResponse::fromImportStats($import->getStats()),
                'completed_at' => now(),
                'expires_at' => now()->addHours((int) config('vendor.export_job_expiry_hours', 24)),
            ]);
        } catch (Throwable $e) {
            Log::error('Vendor import preview failed.', [
                'public_id' => $job->public_id,
                'exception_type' => $e::class,
            ]);

            throw $e;
        }

        Storage::disk('local')->delete($this->filePath);
    }

    public function failed(Throwable $exception): void
    {
        $failed = VendorExportJob::query()
            ->where('public_id', $this->publicId)->where('type', VendorExportJobType::IMPORT_PREVIEW)
            ->whereIn('status', [VendorExportJobStatus::QUEUED->value, VendorExportJobStatus::PROCESSING->value])
            ->update([
                'status' => VendorExportJobStatus::FAILED->value,
                'failure_code' => 'job_failed_permanently',
                'error_message' => null,
            ]);

        if ($failed) {
            Storage::disk('local')->delete($this->filePath);
        }
    }
}
