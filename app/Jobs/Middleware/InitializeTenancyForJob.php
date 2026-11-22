<?php

declare(strict_types=1);

namespace App\Jobs\Middleware;

use App\Contracts\Tenancy\ServicesExistingTenantObligations;
use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Contracts\Queue\Job as QueueJob;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Tenant\App\Models\Tenant;

final readonly class InitializeTenancyForJob
{
    public function __construct(private int $tenantId) {}

    public function handle(object $job, callable $next): mixed
    {
        $tenant = Tenant::withoutActiveScope()->find($this->tenantId);

        if (! $tenant instanceof Tenant) {
            // A held record cannot reference a tenant that has already been removed.
            Log::warning('Tenant background work discarded for removed tenant.', ['tenant_id' => $this->tenantId, 'job_class' => $job::class]);

            return null;
        }

        if ((int) $tenant->is_active !== 1 && ! ($job instanceof ServicesExistingTenantObligations)) {
            $this->hold($job);

            return null;
        }

        $workKey = $this->workKey($job);
        $holdStatus = $this->holdStatus($workKey);
        if (in_array($holdStatus, [2, 3], true)) {
            $this->detachWorkflow($job);

            return null;
        }

        if ($holdStatus === null) {
            return $this->run($tenant, $job, $next);
        }

        $lock = Cache::lock('held-background-work:'.$this->tenantId.':'.$workKey, 3600);
        if (! $lock->get()) {
            $this->release($job);

            return null;
        }

        try {
            if (in_array($this->holdStatus($workKey), [2, 3], true)) {
                $this->detachWorkflow($job);

                return null;
            }

            $result = $this->run($tenant, $job, $next);
            $queueJob = $job->job ?? null;
            if (! $queueJob instanceof QueueJob || (! $queueJob->isReleased() && ! $queueJob->hasFailed())) {
                $this->markCompleted($workKey);
            }

            return $result;
        } finally {
            $lock->release();
        }
    }

    private function run(Tenant $tenant, object $job, callable $next): mixed
    {
        Log::withContext([
            'tenant_id' => $this->tenantId,
            'guard' => null,
            'vendor_id' => null,
            'unit_of_work' => $job::class,
        ]);

        return app(TenantContextInterface::class)->run(
            $tenant,
            Surface::BACKGROUND_WORK,
            Origin::UNIT_OF_WORK,
            fn (): mixed => $next($job),
        );
    }

    private function hold(object $job): void
    {
        if (! Schema::hasTable('held_background_work')) {
            $this->release($job);

            return;
        }

        $queueJob = $job->job ?? null;
        $workKey = $this->workKey($job);
        $connection = $queueJob instanceof QueueJob ? $queueJob->getConnectionName() : null;
        $durable = is_string($connection) && in_array(config('queue.connections.'.$connection.'.driver'), ['database', 'redis', 'sqs', 'beanstalkd'], true);
        $scope = DB::table('held_background_work')->where('tenant_id', $this->tenantId)->where('work_key', $workKey);
        if ((clone $scope)->where('status', 4)->update(['status' => 1, 'updated_at' => now()]) === 0) {
            DB::table('held_background_work')->insertOrIgnore([
                'tenant_id' => $this->tenantId,
                'work_key' => $workKey,
                'job_class' => $job::class,
                'payload' => '',
                'queue_payload' => $durable ? Crypt::encryptString($queueJob->getRawBody()) : null,
                'queue_connection' => $durable ? $connection : null,
                'queue_name' => $durable ? $queueJob->getQueue() : null,
                'held_at' => now(),
                'attempts' => 1,
                'status' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (! $durable) {
            $this->release($job);
        } else {
            // Laravel must not advance the live batch or chain before the replay runs it.
            $this->detachWorkflow($job);
        }
    }

    private function holdStatus(string $workKey): ?int
    {
        if (! Schema::hasTable('held_background_work')) {
            return null;
        }

        $status = DB::table('held_background_work')->where('tenant_id', $this->tenantId)->where('work_key', $workKey)->value('status');

        return $status === null ? null : (int) $status;
    }

    private function markCompleted(string $workKey): void
    {
        DB::table('held_background_work')->where('tenant_id', $this->tenantId)->where('work_key', $workKey)
            ->whereIn('status', [1, 4])->update(['status' => 2, 'queue_payload' => null, 'updated_at' => now()]);
    }

    private function detachWorkflow(object $job): void
    {
        if (isset($job->chained)) {
            $job->chained = [];
        }
        if (isset($job->batchId)) {
            $job->batchId = null;
        }
    }

    private function workKey(object $job): string
    {
        $queueJob = $job->job ?? null;
        if ($queueJob instanceof QueueJob) {
            $payload = json_decode($queueJob->getRawBody(), true);

            return hash('sha256', $payload['uuid'] ?? $queueJob->getRawBody());
        }

        return hash('sha256', serialize($job));
    }

    private function release(object $job): void
    {
        if (method_exists($job, 'release')) {
            $job->release((int) config('tenancy.background_work.release_delay_seconds', 300));
        }
    }
}
