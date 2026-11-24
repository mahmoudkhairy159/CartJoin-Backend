<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\Webhook\App\Services\WebhookPublicationService;

final class PublishWebhookEventJob implements ShouldQueue
{
    use Dispatchable, Queueable, SerializesModels, TenantAwareJob;

    public function __construct(public readonly int $tenantId, private readonly int $eventId)
    {
        $this->onQueue('default');
    }

    public function handle(WebhookPublicationService $publication): void
    {
        $publication->publish($this->tenantId, $this->eventId);
    }
}
