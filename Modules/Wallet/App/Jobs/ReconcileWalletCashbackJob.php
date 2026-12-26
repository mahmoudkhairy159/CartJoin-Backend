<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Wallet\App\Contracts\WalletCashbackInterface;
use Modules\Wallet\App\Contracts\WalletCashbackRepositoryInterface;

final class ReconcileWalletCashbackJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public function __construct(public readonly int $tenantId, public readonly int $after = 0, public readonly ?int $orderId = null)
    {
        $this->onQueue('maintenance');
    }

    public function handle(WalletCashbackInterface $cashback, WalletCashbackRepositoryInterface $repository): void
    {
        if ($this->orderId !== null) {
            $cashback->reconcile($this->tenantId, $this->orderId);

            return;
        }
        $orders = $repository->candidates($this->tenantId, $this->after);
        foreach ($orders as $id) {
            self::dispatch($this->tenantId, orderId: (int) $id);
        }
        if ($orders->count() === 100) {
            self::dispatch($this->tenantId, after: (int) $orders->last());
        }
    }
}
