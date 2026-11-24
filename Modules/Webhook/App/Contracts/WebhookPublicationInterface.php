<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Contracts;

interface WebhookPublicationInterface
{
    public function record(object $event): void;

    public function publishAfterCommit(object $event): void;
}
