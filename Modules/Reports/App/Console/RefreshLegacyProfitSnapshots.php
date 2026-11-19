<?php

declare(strict_types=1);

namespace Modules\Reports\App\Console;

use Illuminate\Console\Command;
use Modules\Reports\App\Contracts\ProfitSnapshotRefreshInterface;

final class RefreshLegacyProfitSnapshots extends Command
{
    protected $signature = 'reports:refresh-legacy-profit';

    protected $description = 'Queue definition-v2 refresh for existing legacy profit snapshot windows.';

    public function handle(ProfitSnapshotRefreshInterface $service): int
    {
        $this->info('Queued '.$service->queueLegacy().' legacy profit snapshot refreshes.');

        return self::SUCCESS;
    }
}
