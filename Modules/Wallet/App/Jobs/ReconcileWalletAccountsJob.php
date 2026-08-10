<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Services\WalletReconciliationService;

/**
 * Nightly reconciliation across all active accounts (T130). Bounded, per-tenant
 * chunks. Idempotent: re-detection refreshes existing cases, never corrects.
 */
final class ReconcileWalletAccountsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TenantAwareJob;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue((string) config('wallet.queues.reconciliation', 'maintenance'));
    }

    public function handle(WalletReconciliationService $service): void
    {
        $batch = (int) config('wallet.reconciliation_batch_size', 500);

        WalletAccount::query()
            ->select('tenant_id')->distinct()->orderBy('tenant_id')
            ->where('tenant_id', $this->tenantId)
            ->chunk($batch, function ($rows) use ($service): void {
                foreach ($rows as $row) {
                    $service->reconcileTenant((int) $row->tenant_id);
                }
            });
    }
}
