<?php

declare(strict_types=1);

namespace Modules\Notification\App\Contracts;

interface CustomerMarketingConsentInterface
{
    public function preferences(int $userId): array;

    public function set(int $userId, string $purpose, string $channel, bool $granted): array;

    public function allows(int $tenantId, int $userId, string $purpose, string $channel): bool;
}
