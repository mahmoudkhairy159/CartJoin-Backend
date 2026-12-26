<?php

declare(strict_types=1);

namespace Modules\Notification\App\Contracts;

interface CustomerMarketingConsentRepositoryInterface
{
    public function rows(int $tenantId, int $userId): array;

    public function record(int $tenantId, int $userId, int $purpose, int $channel, bool $granted, string $version): void;

    public function allows(int $tenantId, int $userId, int $purpose, int $channel, string $version): bool;
}
