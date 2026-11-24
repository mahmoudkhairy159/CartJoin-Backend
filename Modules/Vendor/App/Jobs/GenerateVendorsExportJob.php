<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Vendor\App\Enums\VendorExportJobStatus;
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
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;

    public int $tries = 2;

    public function __construct(
        public readonly string $publicId,
    ) {
        $this->onQueue((string) config('vendor.queues.exports', 'exports'));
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
        $job = DB::transaction(function (): ?VendorExportJob {
            $locked = VendorExportJob::query()
                ->where('public_id', $this->publicId)
                ->lockForUpdate()
                ->first();

            if ($locked === null || $locked->status->isTerminal()) {
                return null;
            }

            $locked->update(['status' => VendorExportJobStatus::PROCESSING->value, 'started_at' => now()]);

            return $locked;
        });

        if ($job === null) {
            return;
        }

        try {
            $filters = $job->filters_snapshot ?? [];
            $export = new VendorsExport($filters, 1000);
            $disk = (string) config('vendor.export_disk', 'local');
            $path = 'vendor_exports/'.$job->public_id.'.xlsx';

            if (! Excel::store($export, $path, $disk, \Maatwebsite\Excel\Excel::XLSX)) {
                throw new \RuntimeException('Export file could not be stored.');
            }

            $rowCount = app(VendorRepository::class)->getVendorsCountForExport($filters);

            $job->update([
                'status' => VendorExportJobStatus::COMPLETED->value,
                'storage_disk' => $disk,
                'file_path' => $path,
                'row_count' => $rowCount,
                'completed_at' => now(),
                'expires_at' => now()->addHours((int) config('vendor.export_job_expiry_hours', 24)),
            ]);
        } catch (Throwable $e) {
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
            ->where('public_id', $this->publicId)
            ->whereIn('status', [VendorExportJobStatus::QUEUED->value, VendorExportJobStatus::PROCESSING->value])
            ->update([
                'status' => VendorExportJobStatus::FAILED->value,
                'failure_code' => 'job_failed_permanently',
                'error_message' => null,
            ]);
    }
}
