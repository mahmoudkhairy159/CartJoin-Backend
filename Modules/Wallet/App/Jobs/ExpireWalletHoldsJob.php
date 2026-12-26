<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Wallet\App\Contracts\WalletHoldExpiryInterface;
use Modules\Wallet\App\Contracts\WalletHoldRepositoryInterface;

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

    public function handle(WalletHoldExpiryInterface $checkout, WalletHoldRepositoryInterface $holds): void
    {
        $batch = (int) config('wallet.expiry_batch_size', 500);
        foreach ($holds->expiringHolds($this->tenantId, $batch) as $hold) {
            $checkout->expireHold($hold);
        }
    }
}
