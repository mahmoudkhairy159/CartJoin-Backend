<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Subscription\App\Contracts\BillingNoticeServiceInterface;

final class DeliverBillingNoticeJob implements ShouldQueue
{
    use Dispatchable,InteractsWithQueue,Queueable,SerializesModels,TenantAwareJob;

    public int $tries = 3;

    public function __construct(public readonly int $tenantId, public readonly int $noticeId)
    {
        $this->onQueue('default');
    }

    public function handle(BillingNoticeServiceInterface $service): void
    {
        $service->deliver($this->tenantId, $this->noticeId);
    }

    public function backoff(): array
    {
        return [30, 120, 600];
    }
}
