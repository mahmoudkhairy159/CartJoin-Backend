<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Wallet\App\Models\WalletHold;
use Modules\Wallet\App\Services\WalletCheckoutService;

/**
 * Expire overdue active holds (T080). Bounded tenant-aware chunks.
 * Scheduler retry or duplicate execution does not repeat financial effects
 * because expiry is terminal-race-safe (a hold already captured is a no-op).
 */
final class ExpireWalletHoldsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TenantAwareJob;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue((string) config('wallet.queues.expiry', 'maintenance'));
    }

    public function handle(WalletCheckoutService $checkout): void
    {
        $batch = (int) config('wallet.expiry_batch_size', 500);

        $query = WalletHold::query()
            ->where('status', 1) // ACTIVE
            ->where('expires_at', '<=', now())
            ->where('tenant_id', $this->tenantId)
            ->select(['id', 'tenant_id', 'wallet_account_id'])
            ->chunkById($batch, function ($holds) use ($checkout): void {
                foreach ($holds as $hold) {
                    $full = WalletHold::query()->whereKey($hold->id)->first();
                    if ($full !== null) {
                        $checkout->expireHold($full);
                    }
                }
            });
    }
}
