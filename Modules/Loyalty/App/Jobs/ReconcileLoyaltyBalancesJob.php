<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;
use Modules\Loyalty\App\Models\LoyaltyReconciliationRun;
use Modules\Loyalty\App\Services\LoyaltyReconciliationService;

/**
 * Per-tenant projection reconciliation. Records mismatches as alerts without
 * mutating financial history.
 */
final class ReconcileLoyaltyBalancesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public int $tries = 1;

    public function __construct(public readonly int $tenantId, public readonly ?int $runId = null)
    {
        $this->onQueue((string) config('loyalty.queues.reconciliation', 'maintenance'));
    }

    public function handle(LoyaltyReconciliationService $service): void
    {
        $run = $this->runId === null
            ? LoyaltyReconciliationRun::create(['tenant_id' => $this->tenantId, 'public_id' => (string) Str::uuid(), 'status' => LoyaltyReconciliationRun::QUEUED])
            : LoyaltyReconciliationRun::where('tenant_id', $this->tenantId)->findOrFail($this->runId);
        if (LoyaltyReconciliationRun::where('tenant_id', $this->tenantId)->whereKey($run->id)
            ->where('status', LoyaltyReconciliationRun::QUEUED)->update(['status' => LoyaltyReconciliationRun::RUNNING]) !== 1) {
            return;
        }
        try {
            $result = $service->reconcileTenant($this->tenantId);
            $run->update(['status' => LoyaltyReconciliationRun::COMPLETED, 'mismatches' => $result['mismatches'], 'completed_at' => now()]);
        } catch (\Throwable $error) {
            $run->update(['status' => LoyaltyReconciliationRun::FAILED, 'error_class' => substr($error::class, 0, 180), 'completed_at' => now()]);
            throw $error;
        }
    }
}
