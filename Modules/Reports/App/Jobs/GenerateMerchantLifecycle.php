<?php

declare(strict_types=1);

namespace Modules\Reports\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Reports\App\Contracts\MerchantLifecycleReportServiceInterface;

final class GenerateMerchantLifecycle implements RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $generationId)
    {
        $this->onQueue('exports');
    }

    public function handle(MerchantLifecycleReportServiceInterface $service): void
    {
        $service->process($this->generationId);
    }
}
