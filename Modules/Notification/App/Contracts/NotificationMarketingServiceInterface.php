<?php

declare(strict_types=1);

namespace Modules\Notification\App\Contracts;

interface NotificationMarketingServiceInterface
{
    public function unsubscribe(int $tenantId, int $userId, string $fingerprint): void;
}
