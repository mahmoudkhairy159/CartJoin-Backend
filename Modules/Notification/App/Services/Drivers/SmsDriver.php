<?php

declare(strict_types=1);

namespace Modules\Notification\App\Services\Drivers;

use Illuminate\Support\Facades\Log;
use Modules\Notification\App\Contracts\NotificationDriverInterface;
use Modules\Notification\App\Contracts\SmsTransportInterface;

final class SmsDriver implements NotificationDriverInterface
{
    public function __construct(private readonly SmsTransportInterface $transport) {}

    public function send(string|array $to, string $title, string $message, array $data = []): bool
    {
        $recipient = is_array($to) ? (string) ($to[0] ?? '') : $to;
        if ($recipient === '') {
            return false;
        }
        $accepted = $this->transport->send($recipient, $title, $message);
        if ($accepted && $this->transport->isTest()) {
            Log::info('Test SMS stored locally; no external message sent.', ['notification_id' => $data['notification_id'] ?? null, 'is_test' => true]);
        }

        return $accepted;
    }
}
