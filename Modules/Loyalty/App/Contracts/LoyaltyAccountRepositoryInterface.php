<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\Loyalty\App\Models\LoyaltyAccount;

interface LoyaltyAccountRepositoryInterface
{
    public function queryForTenant(int $tenantId): Builder;

    public function findByPublicId(int $tenantId, string $publicId, bool $lock = false): ?LoyaltyAccount;

    public function findForUserProgram(int $tenantId, int $userId, int $programId, bool $lock = false): ?LoyaltyAccount;

    public function lockById(int $tenantId, int $accountId): ?LoyaltyAccount;

    public function liabilityTotals(int $tenantId): array;

    public function engagementTotals(int $tenantId): array;

    public function changeReserved(int $tenantId, int $accountId, int $delta): void;

    public function updateProjection(int $tenantId, int $accountId, array $values): void;

    public function createAccount(array $attributes): LoyaltyAccount;

    public function updateAccount(LoyaltyAccount $record, array $values): void;
}
