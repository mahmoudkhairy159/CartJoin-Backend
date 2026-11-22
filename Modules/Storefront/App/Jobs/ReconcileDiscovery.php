<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Storefront\App\Contracts\DiscoveryServiceInterface;

final class ReconcileDiscovery implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    public int $tries = 3;

    public int $backoff = 30;

    public int $uniqueFor = 900;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue('maintenance');
    }

    public function handle(DiscoveryServiceInterface $service): void
    {
        $service->reconcile($this->tenantId);
    }

    public function uniqueId(): string
    {
        return (string) $this->tenantId;
    }
}
