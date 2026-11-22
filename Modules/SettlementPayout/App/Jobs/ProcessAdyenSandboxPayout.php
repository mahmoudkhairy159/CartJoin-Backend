<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Jobs;

use App\Contracts\Tenancy\ServicesExistingTenantObligations;
use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\SettlementPayout\App\Contracts\AdyenPayoutSandboxServiceInterface;

final class ProcessAdyenSandboxPayout implements ShouldQueue, ServicesExistingTenantObligations
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 3;

    public array $backoff = [15, 60];

    public int $timeout = 45;

    public function __construct(public readonly int $tenantId, public readonly int $attemptId, public readonly bool $allowSend)
    {
        $this->onQueue('default');
    }

    public function handle(AdyenPayoutSandboxServiceInterface $service): void
    {
        $service->run($this->tenantId, $this->attemptId, $this->allowSend);
    }
}
