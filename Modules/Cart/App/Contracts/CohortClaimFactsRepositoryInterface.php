<?php

declare(strict_types=1);

namespace Modules\Cart\App\Contracts;

interface CohortClaimFactsRepositoryInterface
{
    public function retain(int $tenantId, int $guestUserId, int $buyerUserId, array $orderIds): void;

    public function hasGuestClaim(int $tenantId, int $guestUserId): bool;

    public function owner(int $tenantId, int $orderId, string $asOf): ?array;
}
