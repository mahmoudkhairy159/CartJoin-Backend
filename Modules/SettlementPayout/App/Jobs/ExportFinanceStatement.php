<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\SettlementPayout\App\Contracts\StatementExportServiceInterface;

final class ExportFinanceStatement implements RunsWithoutTenancy, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $exportId)
    {
        $this->onQueue('exports');
    }

    public function handle(StatementExportServiceInterface $exports): void
    {
        $exports->process($this->exportId);
    }
}
