<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Console;

use Illuminate\Console\Command;
use Modules\Subscription\App\Contracts\BillingNoticeServiceInterface;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Jobs\ProcessSubscriptionCycleJob;

final class ProcessSubscriptionCyclesCommand extends Command
{
    protected $signature = 'subscriptions:process-cycles';

    protected $description = 'Queue due billing transitions; never charge a provider automatically.';

    public function handle(SubscriptionServiceInterface $service, BillingNoticeServiceInterface $notices): int
    {
        $notices->retryPending();
        $notices->processReminders();
        $ids = $service->dueTenantIds();
        foreach ($ids as $tenantId) {
            ProcessSubscriptionCycleJob::dispatch((int) $tenantId);
        }
        $this->info('Queued '.count($ids).' subscription cycle checks.');

        return self::SUCCESS;
    }
}
