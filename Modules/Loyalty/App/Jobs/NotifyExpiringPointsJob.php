<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Loyalty\App\Services\LoyaltyNotificationService;

/**
 * Queue expiry-reminder notifications (deduplicated by tenant + source event +
 * template). Dispatches per-tenant so tenant-timezone offsets apply.
 */
final class NotifyExpiringPointsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue((string) config('loyalty.queues.reminders', 'default'));
    }

    public function handle(LoyaltyNotificationService $service): void
    {
        $service->sendExpiryReminders($this->tenantId);
    }
}
