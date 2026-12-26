<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Invoice\App\Contracts\OrderDraftRepositoryInterface;

final class QueueDueOrderDraftReminders implements RunsWithoutTenancy, ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $uniqueFor = 300;

    public function __construct()
    {
        $this->onQueue('maintenance');
    }

    public function handle(OrderDraftRepositoryInterface $drafts): void
    {
        $drafts->eachDueReminder(fn (int $tenantId, int $id) => DeliverOrderDraftReminder::dispatch($tenantId, $id));
    }
}
