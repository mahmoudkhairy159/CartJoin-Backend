<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Webhook\App\Contracts\WebhookRetentionRepositoryInterface;

final class PruneWebhookDataJob implements RunsWithoutTenancy, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3600;

    public function handle(WebhookRetentionRepositoryInterface $retention): void
    {
        foreach ($retention->tenantIds() as $tenantId) {
            $retention->prune($tenantId);
        }
    }
}
