<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\PriceList\App\Contracts\PriceListCsvServiceInterface;
use Modules\PriceList\App\Enums\PriceListCsvKind;
use Throwable;

final class RunPriceListCsv implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 1;

    public int $timeout = 60;

    public bool $failOnTimeout = true;

    public function __construct(public readonly string $runId, public readonly int $tenantId, PriceListCsvKind $kind)
    {
        $this->onQueue($kind === PriceListCsvKind::IMPORT ? 'imports' : 'exports');
    }

    public function handle(PriceListCsvServiceInterface $csv): void
    {
        $csv->run($this->runId, $this->tenantId);
    }

    public function failed(Throwable $exception): void
    {
        app(PriceListCsvServiceInterface::class)->fail($this->runId, $this->tenantId);
    }
}
