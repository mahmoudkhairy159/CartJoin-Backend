<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Modules\VendorAdmin\App\Exports\VendorAdminsExport;
use Throwable;

/**
 * PERF-001: generates the staff export workbook off the API request worker.
 * $filters are pre-scoped by the caller exactly as the previous synchronous
 * Excel::download() flow was — Admin: whatever the platform admin submitted
 * (cross-vendor by design); Vendor: VendorAdminController::exportFilters()
 * force-merges the authenticated vendor id — so this job trusts the filters
 * array as-is and never resolves tenancy/vendor context itself.
 */
final class ExportVendorAdminsJob implements RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;

    public int $tries = 2;

    public string $queue = 'exports';

    public function __construct(
        private readonly array $filters,
        private readonly int $chunkSize,
        public readonly string $jobId,
    ) {
        $this->onQueue('exports');
    }

    public function handle(): void
    {
        $export = new VendorAdminsExport($this->filters, $this->chunkSize);
        $path = $this->artifactPath();

        Excel::store($export, $path, 'local', ExcelFormat::XLSX);

        Log::info('Vendor staff export completed.', [
            'job_id' => $this->jobId,
            'path' => $path,
        ]);
    }

    public function failed(Throwable $exception): void
    {
        Log::error('Vendor staff export failed permanently.', [
            'job_id' => $this->jobId,
            'error' => $exception->getMessage(),
        ]);
    }

    private function artifactPath(): string
    {
        return 'vendor_admin_exports/'.$this->jobId.'/vendor_admins_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';
    }
}
