<?php

declare(strict_types=1);

namespace Modules\Notification\App\Contracts;

/** Dedicated no-network acceptance, never generic email/SMS jobs. */
interface ReviewReminderTransportInterface
{
    public function available(): bool;

    public function acceptInbox(int $tenantId, int $userId, string $key, string $title, string $message, array $metadata): bool;

    public function acceptSmsTest(int $tenantId, string $key, string $phone, string $language, int $products): bool;
}
