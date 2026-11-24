<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Jobs\ProcessSubscriptionCycleJob;

final class ProcessSubscriptionCyclesCommand extends Command
{
    protected $signature = 'subscriptions:process-cycles';

    protected $description = 'Queue due billing transitions; never charge a provider automatically.';

    public function handle(SubscriptionServiceInterface $service): int
    {
        $count = 0;
        $cursor = 0;
        while ($ids = $service->dueTenantIds($cursor)) {
            foreach ($ids as $tenantId) {
                $cursor = (int) $tenantId;
                ProcessSubscriptionCycleJob::dispatch($cursor);
                $count++;
            }
        }
        Cache::put('subscriptions:cycles:last-seen', now()->toIso8601String(), now()->addDay());
        $this->info('Queued '.$count.' subscription cycle checks.');

        return self::SUCCESS;
    }
}
