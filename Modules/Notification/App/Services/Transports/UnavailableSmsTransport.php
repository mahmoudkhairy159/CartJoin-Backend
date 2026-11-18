<?php

declare(strict_types=1);

namespace Modules\Notification\App\Services\Transports;

use Modules\Notification\App\Contracts\SmsTransportInterface;

final class UnavailableSmsTransport implements SmsTransportInterface
{
    public function send(string $recipient, string $title, string $message): bool
    {
        return false;
    }

    public function isTest(): bool
    {
        return false;
    }

    public function readTestMessage(string $recipient): ?array
    {
        throw new \RuntimeException('No test SMS adapter is selected.');
    }
}
