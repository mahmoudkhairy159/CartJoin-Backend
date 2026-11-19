<?php

declare(strict_types=1);

namespace Modules\Review\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Review\App\Contracts\ReviewReminderOperationsInterface;

final class DeliverReviewReminder implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 1;

    public function __construct(public readonly int $tenantId, public readonly int $workId)
    {
        $this->onQueue('default');
    }

    public function handle(ReviewReminderOperationsInterface $operations): void
    {
        $operations->deliver($this->tenantId, $this->workId);
    }
}
