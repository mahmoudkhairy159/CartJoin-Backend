<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Wallet\App\Contracts\WalletReconciliationServiceInterface;
use Modules\Wallet\App\Contracts\WalletReviewRunRepositoryInterface;
use Modules\Wallet\App\Services\WalletReviewRuns;

final class ProcessWalletReviewRun implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 5;

    public array $backoff = [15, 60, 120, 300];

    public function __construct(public int $tenantId, public string $runId)
    {
        $this->onQueue((string) config('wallet.queues.reconciliation', 'maintenance'));
    }

    public function handle(WalletReviewRuns $runs, WalletReconciliationServiceInterface $reconciliation): void
    {
        for ($i = 0; $i < 25; $i++) {
            if (! $runs->step($this->tenantId, $this->runId, $reconciliation)) {
                return;
            }
        }
        self::dispatch($this->tenantId, $this->runId);
    }

    public function failed(?\Throwable $error): void
    {
        app(WalletReviewRunRepositoryInterface::class)->markFailed($this->tenantId, $this->runId);
    }
}
