<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Loyalty\App\Services\LoyaltyReconciliationService;

/**
 * Per-tenant projection reconciliation. Records mismatches as alerts without
 * mutating financial history.
 */
final class ReconcileLoyaltyBalancesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue((string) config('loyalty.queues.reconciliation', 'maintenance'));
    }

    public function handle(LoyaltyReconciliationService $service): void
    {
        $service->reconcileTenant($this->tenantId);
    }
}
