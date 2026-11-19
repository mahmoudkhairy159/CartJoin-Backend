<?php

declare(strict_types=1);

namespace Modules\Commission\App\Contracts;

interface CommissionAvailabilityRepositoryInterface
{
    public function available(): bool;

    public function pendingForOrder(int $tenantId, int $orderId): array;

    public function pendingPage(int $afterId, int $limit): array;

    public function promote(int $tenantId, int $orderId, int $vendorId, string $availableAt, string $fundedAt, string $recordedAt): int;
}
