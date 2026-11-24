<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Listeners;

use Modules\Webhook\App\Contracts\WebhookPublicationInterface;

final class RecordOutboundWebhook
{
    public function __construct(private readonly WebhookPublicationInterface $publication) {}

    public function handle(object $event): void
    {
        $this->publication->record($event);
    }
}
