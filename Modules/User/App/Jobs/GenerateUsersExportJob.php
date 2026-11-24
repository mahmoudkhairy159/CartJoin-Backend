<?php

declare(strict_types=1);

namespace Modules\User\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Enums\UserExportJobStatus;
use Modules\User\App\Exports\UsersExport;
use Modules\User\App\Models\UserExportJob;
use Throwable;

/**
 * PERF-001: generates the users XLSX export on the `exports` queue instead
 * of inside the request (see documentation/gaps-enhancements-bugs/User/PERF-001-*.md).
 *
 * Job metadata is loaded centrally. Store exports then run under their
 * captured tenant context with an independent relationship predicate.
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
            $disk = (string) config('user.export_disk', 'local');
            $path = 'user_exports/'.$job->public_id.'.xlsx';
            if ($job->requester_guard === 'tenant-api') {
                $context = app(TenantContextInterface::class);
                $tenant = $context->resolve((int) $job->tenant_id, Surface::BACKGROUND_WORK);
                $requester = TenantAdmin::query()->eligible()->where('tenant_id', $tenant->id)
                    ->find($job->requester_id);
                if (! $requester?->hasPermission('users.export')) {
                    throw new \RuntimeException('Customer export access was revoked.');
                }
                $filters = array_intersect_key($filters, array_flip(['search', 'isActive', 'blocked', 'verified', 'createdBetween']));
                $filters['customerTenantId'] = (int) $tenant->id;
                $filters['registeredCustomer'] = 1;
                $rowCount = $context->run($tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK,
                    fn () => $this->storeExport($filters, $path, $disk));
            } else {
                $rowCount = $this->storeExport($filters, $path, $disk);
            }

            $job->update([
                'status' => UserExportJobStatus::COMPLETED->value,
                'storage_disk' => $disk,
                'file_path' => $path,
                'row_count' => $rowCount,
                'completed_at' => now(),
                'expires_at' => now()->addHours((int) config('user.export_job_expiry_hours', 24)),
            ]);
        } catch (Throwable $e) {
            Log::error('User export generation failed.', [
                'public_id' => $job->public_id,
                'exception_type' => $e::class,
            ]);

            throw new \RuntimeException('User export failed. Reference '.$job->public_id);
        }
    }

    public function failed(Throwable $exception): void
    {
        UserExportJob::query()
            ->where('public_id', $this->publicId)
            ->whereIn('status', [UserExportJobStatus::QUEUED->value, UserExportJobStatus::PROCESSING->value])
            ->update([
                'status' => UserExportJobStatus::FAILED->value,
                'failure_code' => 'job_failed_permanently',
                'error_message' => __('basemodule::app.something-went-wrong'),
            ]);
    }

    private function storeExport(array $filters, string $path, string $disk): int
    {
        $export = new UsersExport($filters, 1000);
        if (! Excel::store($export, $path, $disk, \Maatwebsite\Excel\Excel::XLSX)) {
            throw new \RuntimeException('Unable to store customer export.');
        }

        return $export->query()->count();
    }
}
