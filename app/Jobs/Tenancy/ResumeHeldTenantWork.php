<?php

declare(strict_types=1);

namespace App\Jobs\Tenancy;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Throwable;

final class ResumeHeldTenantWork implements RunsWithoutTenancy, ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $uniqueFor = 300;

    public function handle(): void
    {
        $cutoff = now()->subHours((int) config('tenancy.background_work.max_hold_hours', 168));
        DB::table('held_background_work')->where('status', 1)->where('held_at', '<=', $cutoff)
            ->update(['status' => 3, 'queue_payload' => null, 'quarantined_reason' => 'Maximum suspension hold elapsed.', 'updated_at' => now()]);

        DB::table('held_background_work')->where('status', 4)->where('held_at', '<=', $cutoff)
            ->update(['status' => 3, 'queue_payload' => null, 'quarantined_reason' => 'Held work replay never completed.', 'updated_at' => now()]);

        $pending = DB::table('held_background_work as work')->join('tenants', 'tenants.id', '=', 'work.tenant_id')
            ->where('tenants.is_active', 1)->where('work.status', 1)->whereNotNull('work.queue_payload')
            ->orderBy('work.id')->limit(100)->get(['work.id', 'work.tenant_id']);

        foreach ($pending as $item) {
            try {
                DB::transaction(function () use ($item): void {
                    $tenant = DB::table('tenants')->where('id', $item->tenant_id)->lockForUpdate()->first(['is_active']);
                    if ($tenant === null || (int) $tenant->is_active !== 1) {
                        return;
                    }

                    $record = DB::table('held_background_work')->where('id', $item->id)->where('tenant_id', $item->tenant_id)->where('status', 1);
                    $job = (clone $record)->lockForUpdate()->first();
                    if ($job === null) {
                        return;
                    }

                    Queue::connection($job->queue_connection)->pushRaw(Crypt::decryptString($job->queue_payload), $job->queue_name);
                    $record->update(['status' => 4, 'attempts' => DB::raw('attempts + 1'), 'updated_at' => now()]);
                });
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }
}
