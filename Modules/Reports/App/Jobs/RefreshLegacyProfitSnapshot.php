<?php

declare(strict_types=1);

namespace Modules\Reports\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Reports\App\Contracts\ProfitSnapshotRefreshInterface;
use Modules\Reports\App\DTOs\ProfitSnapshotIdentity;

final class RefreshLegacyProfitSnapshot implements RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable,Queueable;

    public int $tries = 3;

    public function __construct(public readonly ProfitSnapshotIdentity $identity)
    {
        $this->onQueue('maintenance');
    }

    public function handle(ProfitSnapshotRefreshInterface $service): void
    {
        $service->refresh($this->identity);
    }
}
