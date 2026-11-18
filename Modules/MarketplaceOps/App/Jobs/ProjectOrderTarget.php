<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Jobs;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\MarketplaceOps\App\Contracts\ServiceTargetProjectorInterface;
use Modules\Tenant\App\Models\Tenant;

final class ProjectOrderTarget implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public int $timeout = 60;

    public function __construct(public readonly int $tenantId, public readonly int $orderId)
    {
        $this->onQueue('maintenance');
        $this->afterCommit();
    }

    public function backoff(): array
    {
        return [10, 30, 120, 300];
    }

    public function handle(TenantContextInterface $context, ServiceTargetProjectorInterface $projector): void
    {
        $tenant = Tenant::query()->find($this->tenantId);
        if (! $tenant) {
            return;
        }
        $context->run($tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK, fn () => $projector->project($this->tenantId, $this->orderId));
    }
}
