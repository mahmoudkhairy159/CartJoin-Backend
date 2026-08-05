<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Contracts;

interface LoyaltyAccountServiceInterface
{
    /**
     * Resolve the user's own active/default-program account, lazily enrolling
     * only when policy permits.
     */
    public function ownAccount(int $tenantId, int $userId): array;

    public function ownHistory(int $tenantId, int $userId, array $filters = [], int $perPage = 15): array;

    public function ownExpiringPoints(int $tenantId, int $userId): array;

    public function listAccounts(int $tenantId, array $filters = [], int $perPage = 15): array;

    public function showAccount(int $tenantId, string $accountPublicId): array;

    public function suspendAccount(int $tenantId, int $actorId, string $accountPublicId, string $reason): array;

    public function resumeAccount(int $tenantId, int $actorId, string $accountPublicId): array;
}
