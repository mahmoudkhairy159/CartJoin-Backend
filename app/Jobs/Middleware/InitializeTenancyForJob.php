<?php

declare(strict_types=1);

namespace App\Jobs\Middleware;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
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
            $this->quarantine($job, 'Tenant no longer exists.');

            return null;
        }

        if ((int) $tenant->is_active !== 1) {
            $this->hold($job);

            return null;
        }

        Log::withContext([
            'tenant_id' => $this->tenantId,
            'guard' => null,
            'vendor_id' => null,
            'unit_of_work' => $job::class,
        ]);

        $result = app(TenantContextInterface::class)->run(
            $tenant,
            Surface::BACKGROUND_WORK,
            Origin::UNIT_OF_WORK,
            fn (): mixed => $next($job),
        );

        $this->markReleased($job);

        return $result;
    }

    private function hold(object $job): void
    {
        if (! Schema::hasTable('held_background_work')) {
            $this->release($job);

            return;
        }

        $existing = DB::table('held_background_work')
            ->where('tenant_id', $this->tenantId)
            ->where('job_class', $job::class)
            ->where('status', 1)
            ->first();
        $maxHoldHours = (int) config('tenancy.background_work.max_hold_hours', 168);

        if ($existing !== null && now()->diffInHours($existing->held_at) >= $maxHoldHours) {
            DB::table('held_background_work')
                ->where('id', $existing->id)
                ->where('tenant_id', $this->tenantId)
                ->update([
                    'status' => 3,
                    'quarantined_reason' => 'Maximum suspension hold elapsed.',
                    'updated_at' => now(),
                ]);
            Log::critical('Tenant background work quarantined after maximum hold.', ['tenant_id' => $this->tenantId, 'job_class' => $job::class]);

            return;
        }

        if ($existing === null) {
            DB::table('held_background_work')->insert([
                'tenant_id' => $this->tenantId,
                'job_class' => $job::class,
                'payload' => base64_encode(serialize($job)),
                'held_at' => now(),
                'attempts' => 1,
                'status' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            DB::table('held_background_work')
                ->where('id', $existing->id)
                ->where('tenant_id', $this->tenantId)
                ->increment('attempts', 1, ['updated_at' => now()]);
        }

        $this->release($job);
    }

    private function quarantine(object $job, string $reason): void
    {
        if (Schema::hasTable('held_background_work')) {
            DB::table('held_background_work')->insert([
                'tenant_id' => $this->tenantId,
                'job_class' => $job::class,
                'payload' => base64_encode(serialize($job)),
                'held_at' => now(),
                'attempts' => 0,
                'status' => 3,
                'quarantined_reason' => $reason,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Log::critical('Tenant background work quarantined.', ['tenant_id' => $this->tenantId, 'job_class' => $job::class, 'reason' => $reason]);
    }

    private function markReleased(object $job): void
    {
        if (Schema::hasTable('held_background_work')) {
            DB::table('held_background_work')
                ->where('tenant_id', $this->tenantId)
                ->where('job_class', $job::class)
                ->where('status', 1)
                ->update(['status' => 2, 'updated_at' => now()]);
        }
    }

    private function release(object $job): void
    {
        if (method_exists($job, 'release')) {
            $job->release((int) config('tenancy.background_work.release_delay_seconds', 300));
        }
    }
}
