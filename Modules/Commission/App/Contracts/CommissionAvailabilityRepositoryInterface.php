<?php

declare(strict_types=1);

namespace Modules\Commission\App\Contracts;

interface CommissionAvailabilityRepositoryInterface
{
    public function available(): bool;

    public function lockTenantForPosting(int $tenantId): void;

    public function pendingForOrder(int $tenantId, int $orderId): array;

    public function pendingPage(int $afterId, int $limit): array;

    public function promote(int $tenantId, int $orderId, int $vendorId, array $commissionIds, string $availableAt, string $fundedAt, string $recordedAt): int;

    public function retainCouponReviewProof(int $tenantId, int $orderId, int $vendorId, string $fundedAt, string $recordedAt): void;

    public function heldSubsidy(int $tenantId, int $vendorId, int $currencyId, int $commissionId): ?object;

    public function promoteReviewedSubsidy(int $tenantId, int $vendorId, int $currencyId, int $commissionId, string $availableAt): bool;
}
