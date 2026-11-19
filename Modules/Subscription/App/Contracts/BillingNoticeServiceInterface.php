<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

interface BillingNoticeServiceInterface
{
    public function enqueue(int $tenantId, string $sourceKey, string $action, array $data): void;

    public function recordAudit(int $tenantId, int $auditId, string $action, array $data): void;

    public function queueQuotaWarnings(int $tenantId, string $resource): void;

    public function processReminders(): int;

    public function retryPending(): int;

    public function deliver(int $tenantId, int $noticeId): void;

    public function history(int $tenantId): array;

    public function retry(int $tenantId, int $noticeId): array;
}
