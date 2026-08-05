<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Queue expiry-reminder notifications (deduplicated by tenant + source event +
 * template). Dispatches per-tenant so tenant-timezone offsets apply.
 */
final class NotifyExpiringPointsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly ?int $tenantId = null)
    {
        $this->onQueue((string) config('loyalty.queues.reminders', 'default'));
    }

    public function handle(\Modules\Loyalty\App\Services\LoyaltyNotificationService $service): void
    {
        $service->sendExpiryReminders($this->tenantId);
    }
}
