<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Jobs;

use App\Contracts\Tenancy\ServicesExistingTenantObligations;
use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\SettlementPayout\App\Contracts\PayoutReconciliationServiceInterface;

final class ClassifyPayoutReconciliationImport implements ShouldQueue, ServicesExistingTenantObligations
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 3;

    public int $timeout = 60;

    public array $backoff = [15, 60];

    public function __construct(
        public readonly int $tenantId,
        public readonly int $importId,
        public readonly int $dispatchVersion,
    ) {
        $this->onQueue('imports');
    }

    public function handle(PayoutReconciliationServiceInterface $reconciliation): void
    {
        $reconciliation->process($this->tenantId, $this->importId, $this->dispatchVersion);
    }

    public function failed(\Throwable $exception): void
    {
        app(PayoutReconciliationServiceInterface::class)->markFailed($this->tenantId, $this->importId, $this->dispatchVersion);
    }
}
