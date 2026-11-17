<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

interface BillingNoticeServiceInterface
{
    public function enqueue(int $tenantId, string $sourceKey, string $action, array $data): void;

    public function processReminders(): int;

    public function retryPending(): int;

    public function deliver(int $tenantId, int $noticeId): void;
}
