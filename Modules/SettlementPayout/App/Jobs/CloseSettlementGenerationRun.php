<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Jobs;

use App\Contracts\Tenancy\ServicesExistingTenantObligations;
use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\SettlementPayout\App\Contracts\SettlementGenerationRunServiceInterface;

final class CloseSettlementGenerationRun implements ShouldQueue, ServicesExistingTenantObligations
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 3;

    public int $backoff = 30;

    public int $timeout = 60;

    public function __construct(public readonly int $tenantId, public readonly int $runId, public readonly int $revision)
    {
        $this->onQueue('default');
    }

    public function handle(SettlementGenerationRunServiceInterface $service): void
    {
        $service->run($this->tenantId, $this->runId, $this->revision);
    }

    public function failed(\Throwable $exception): void
    {
        app(SettlementGenerationRunServiceInterface::class)->markFailed($this->tenantId, $this->runId, $this->revision);
    }
}
