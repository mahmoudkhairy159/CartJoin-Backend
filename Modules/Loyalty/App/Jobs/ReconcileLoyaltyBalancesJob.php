<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Per-tenant projection reconciliation. Records mismatches as alerts without
 * mutating financial history.
 */
final class ReconcileLoyaltyBalancesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly ?int $tenantId = null)
    {
        $this->onQueue((string) config('loyalty.queues.reconciliation', 'maintenance'));
    }

    public function handle(\Modules\Loyalty\App\Services\LoyaltyReconciliationService $service): void
    {
        if ($this->tenantId !== null) {
            $service->reconcileTenant($this->tenantId);

            return;
        }

        $batch = (int) config('loyalty.reconciliation_batch_size', 500);
        \Modules\Loyalty\App\Models\LoyaltyAccount::query()
            ->select('tenant_id')
            ->distinct()
            ->orderBy('tenant_id')
            ->chunk($batch, function ($rows) use ($service): void {
                foreach ($rows as $row) {
                    $service->reconcileTenant((int) $row->tenant_id);
                }
            });
    }
}
