<?php

declare(strict_types=1);

namespace Modules\Notification\App\Contracts;

interface SmsTransportInterface
{
    public function send(string $recipient, string $title, string $message): bool;

    public function isTest(): bool;

    public function readTestMessage(string $recipient): ?array;
}
