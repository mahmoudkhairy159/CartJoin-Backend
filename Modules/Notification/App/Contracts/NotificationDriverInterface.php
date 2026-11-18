<?php

declare(strict_types=1);

namespace Modules\Notification\App\Contracts;

interface NotificationDriverInterface
{
    /**
     * Send notification
     *
     * @param  string|array  $to  Recipient(s) - can be a single value or array for FCM tokens
     * @param  string  $title  Notification title
     * @param  string  $message  Notification message
     * @param  array  $data  Additional data
     * @return bool|array Boolean for simple success/failure, array for detailed results (FCM tokens)
     */
    public function send(string|array $to, string $title, string $message, array $data = []): bool|array;
}
