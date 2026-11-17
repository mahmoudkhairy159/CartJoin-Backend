<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;

final class ProcessSubscriptionCycleJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue('maintenance');
    }

    public function handle(SubscriptionServiceInterface $service): void
    {
        $service->processCycle($this->tenantId);
    }

    public function backoff(): array
    {
        return [60, 300, 900];
    }
}
