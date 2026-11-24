<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Tenant\App\Models\Tenant;
use Modules\Webhook\App\Repositories\WebhookRetentionRepository;

final class PruneWebhookDataJob implements RunsWithoutTenancy, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3600;

    public function handle(WebhookRetentionRepository $retention): void
    {
        foreach (Tenant::withoutActiveScope()->select('id')->lazyById(100) as $tenant) {
            $retention->prune((int) $tenant->id);
        }
    }
}
