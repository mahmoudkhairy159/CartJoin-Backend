<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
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
use Modules\Vendor\App\Exports\VendorsExport;
use Modules\Vendor\App\Models\VendorExportJob;
use Modules\Vendor\App\Repositories\VendorRepository;
use Throwable;

/**
 * PERF-001: generates the vendors XLSX export on the `exports` queue instead
 * of inside the request (see documentation/gaps-enhancements-bugs/Vendor/PERF-001-*.md).
 */
final class GenerateVendorsExportJob implements RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, ProcessesSpreadsheetRequests, Queueable, SerializesModels;

    public int $timeout = 900;

    public int $tries = 2;

    public function __construct(
        public readonly string $publicId,
    ) {
        $this->onQueue((string) config('vendor.queues.exports', 'exports'));
    }

    private function generate(): void
    {
        $job = $this->claimSpreadsheet(VendorExportJob::class, VendorExportJobType::EXPORT, VendorExportJobStatus::PROCESSING);

        if ($job === null) {
            return;
        }

        try {
            $this->requireAdminPermission($job->requester_id, 'vendors.export');
            $filters = $job->filters_snapshot ?? [];
            $export = new VendorsExport($filters, 1000);
            $disk = (string) config('vendor.export_disk', 'local');
            $path = 'vendor_exports/'.$job->public_id.'.xlsx';

            if (! Excel::store($export, $path, $disk, \Maatwebsite\Excel\Excel::XLSX)) {
                throw new \RuntimeException('Export file could not be stored.');
            }

            $rowCount = app(VendorRepository::class)->getVendorsCountForExport($filters);

            $this->recordProgress($job, [
                'status' => VendorExportJobStatus::COMPLETED->value,
                'storage_disk' => $disk,
                'file_path' => $path,
                'row_count' => $rowCount,
                'completed_at' => now(),
                'expires_at' => now()->addHours((int) config('vendor.export_job_expiry_hours', 24)),
            ]);
        } catch (Throwable $e) {
            if (isset($disk, $path)) {
                Storage::disk($disk)->delete($path);
            }
            Log::error('Vendor export generation failed.', [
                'public_id' => $job->public_id,
                'exception_type' => $e::class,
            ]);

            throw $e;
        }
    }

    public function failed(Throwable $exception): void
    {
        VendorExportJob::query()
            ->where('public_id', $this->publicId)->where('type', VendorExportJobType::EXPORT)
            ->whereIn('status', [VendorExportJobStatus::QUEUED->value, VendorExportJobStatus::PROCESSING->value])
            ->update([
                'status' => VendorExportJobStatus::FAILED->value,
                'failure_code' => 'job_failed_permanently',
                'error_message' => null,
            ]);
    }
}
