<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Jobs;

use App\Contracts\Tenancy\ServicesExistingTenantObligations;
use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\SettlementPayout\App\Contracts\MerchantStatementReconciliationInterface;

final class ReconcileMerchantStatement implements ShouldQueue, ServicesExistingTenantObligations
{
    use Dispatchable, Queueable, TenantAwareJob;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(public readonly int $tenantId, public readonly int $statementId)
    {
        $this->onQueue('maintenance');
    }

    public function handle(MerchantStatementReconciliationInterface $service): void
    {
        $service->reconcile($this->tenantId, $this->statementId);
    }
}
