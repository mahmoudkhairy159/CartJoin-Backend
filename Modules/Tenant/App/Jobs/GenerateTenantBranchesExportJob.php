<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Jobs;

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
use Modules\Tenant\App\Enums\TenantBranchExportJobStatus;
use Modules\Tenant\App\Exports\TenantBranchesExport;
use Modules\Tenant\App\Models\TenantBranchExportJob;
use Modules\Tenant\App\Repositories\TenantBranchRepository;
use Throwable;

/**
 * PERF-001: generates the tenant branches XLSX export on the `exports` queue
 * instead of inside the request (see documentation/gaps-enhancements-bugs/Tenant/PERF-001-*.md).
 */
final class GenerateTenantBranchesExportJob implements RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;

    public int $tries = 2;

    public function __construct(
        public readonly string $publicId,
    ) {
        $this->onQueue((string) config('tenant.queues.exports', 'exports'));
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
        $job = DB::transaction(function (): ?TenantBranchExportJob {
            $locked = TenantBranchExportJob::query()
                ->where('public_id', $this->publicId)
                ->lockForUpdate()
                ->first();

            if ($locked === null || $locked->status->isTerminal()) {
                return null;
            }

            $locked->update(['status' => TenantBranchExportJobStatus::PROCESSING->value, 'started_at' => now()]);

            return $locked;
        });

        if ($job === null) {
            return;
        }

        try {
            $filters = $job->filters_snapshot ?? [];
            $export = new TenantBranchesExport($filters, 1000);
            $disk = (string) config('tenant.export_disk', 'local');
            $path = 'tenant_branch_exports/'.$job->public_id.'.xlsx';

            if (! Excel::store($export, $path, $disk, \Maatwebsite\Excel\Excel::XLSX)) {
                throw new \RuntimeException('Export file could not be stored.');
            }

            $rowCount = app(TenantBranchRepository::class)->getTenantBranchesCountForExport($filters);

            $job->update([
                'status' => TenantBranchExportJobStatus::COMPLETED->value,
                'storage_disk' => $disk,
                'file_path' => $path,
                'row_count' => $rowCount,
                'completed_at' => now(),
                'expires_at' => now()->addHours((int) config('tenant.export_job_expiry_hours', 24)),
            ]);
        } catch (Throwable $e) {
            Log::error('Tenant branch export generation failed.', [
                'public_id' => $job->public_id,
                'exception_type' => $e::class,
            ]);

            throw $e;
        }
    }

    public function failed(Throwable $exception): void
    {
        TenantBranchExportJob::query()
            ->where('public_id', $this->publicId)
            ->whereIn('status', [TenantBranchExportJobStatus::QUEUED->value, TenantBranchExportJobStatus::PROCESSING->value])
            ->update([
                'status' => TenantBranchExportJobStatus::FAILED->value,
                'failure_code' => 'job_failed_permanently',
                'error_message' => null,
            ]);
    }
}
