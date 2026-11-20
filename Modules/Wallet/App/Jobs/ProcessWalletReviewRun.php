<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\App\Services\WalletReconciliationService;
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

    public function handle(WalletReviewRuns $runs, WalletReconciliationService $reconciliation): void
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
        DB::table('wallet_reconciliation_runs')->where('tenant_id', $this->tenantId)->where('public_id', $this->runId)
            ->whereIn('status', [1, 2])->update(['status' => 4, 'updated_at' => now()]);
    }
}
