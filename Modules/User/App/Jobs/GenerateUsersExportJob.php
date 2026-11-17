<?php

declare(strict_types=1);

namespace Modules\User\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use Modules\User\App\Enums\UserExportJobStatus;
use Modules\User\App\Exports\UsersExport;
use Modules\User\App\Models\UserExportJob;
use Modules\User\App\Repositories\UserRepository;
use Throwable;

/**
 * PERF-001: generates the users XLSX export on the `exports` queue instead
 * of inside the request (see documentation/gaps-enhancements-bugs/User/PERF-001-*.md).
 *
 * Runs without tenancy: an admin export's filters may span tenants, and a
 * tenant export already carries `tenantId` inside filters_snapshot which the
 * repository filter applies explicitly (defense in depth per the tenant
 * isolation convention).
 */
final class GenerateUsersExportJob implements RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;

    public int $tries = 2;

    public function __construct(
        public readonly string $publicId,
    ) {
        $this->onQueue((string) config('user.queues.exports', 'exports'));
    }

    public function handle(): void
    {
        $job = DB::transaction(function (): ?UserExportJob {
            $locked = UserExportJob::query()
                ->where('public_id', $this->publicId)
                ->lockForUpdate()
                ->first();

            if ($locked === null || $locked->status->isTerminal()) {
                return null;
            }

            $locked->update(['status' => UserExportJobStatus::PROCESSING->value, 'started_at' => now()]);

            return $locked;
        });

        if ($job === null) {
            return;
        }

        try {
            $filters = $job->filters_snapshot ?? [];
            if ($job->requester_guard === 'tenant-api') {
                if (! $job->tenant_id) {
                    throw new \RuntimeException('Tenant export has no authorized store.');
                }
                unset($filters['tenantId']);
                $filters['customerTenantId'] = (int) $job->tenant_id;
            }
            $export = new UsersExport($filters, 1000);
            $disk = (string) config('user.export_disk', 'local');
            $path = 'user_exports/'.$job->public_id.'.xlsx';

            Excel::store($export, $path, $disk, \Maatwebsite\Excel\Excel::XLSX);

            $rowCount = app(UserRepository::class)->countForExport($filters);

            $job->update([
                'status' => UserExportJobStatus::COMPLETED->value,
                'storage_disk' => $disk,
                'file_path' => $path,
                'row_count' => $rowCount,
                'completed_at' => now(),
                'expires_at' => now()->addHours((int) config('user.export_job_expiry_hours', 24)),
            ]);
        } catch (Throwable $e) {
            $job->update([
                'status' => UserExportJobStatus::FAILED->value,
                'failure_code' => 'generation_error',
                'error_message' => $e->getMessage(),
            ]);

            Log::error('User export generation failed.', [
                'public_id' => $job->public_id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    public function failed(Throwable $exception): void
    {
        UserExportJob::query()
            ->where('public_id', $this->publicId)
            ->where('status', '!=', UserExportJobStatus::COMPLETED->value)
            ->update([
                'status' => UserExportJobStatus::FAILED->value,
                'failure_code' => 'job_failed_permanently',
                'error_message' => $exception->getMessage(),
            ]);
    }
}
