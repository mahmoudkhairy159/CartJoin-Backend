<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Subscription\App\Contracts\BillingNoticeServiceInterface;

final class EvaluateSubscriptionQuotaWarning implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, Queueable, TenantAwareJob;

    public int $tries = 3;

    public int $uniqueFor = 600;

    public function __construct(public readonly int $tenantId, public readonly string $resource)
    {
        $this->onQueue('maintenance');
    }

    public function uniqueId(): string
    {
        return $this->tenantId.':'.$this->resource;
    }

    public function handle(BillingNoticeServiceInterface $notices): void
    {
        $notices->queueQuotaWarnings($this->tenantId, $this->resource);
    }
}
