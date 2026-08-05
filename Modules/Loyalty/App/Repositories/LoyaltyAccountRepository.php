<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Repositories;

use Modules\Loyalty\App\Contracts\LoyaltyAccountRepositoryInterface;
use Modules\Loyalty\App\Models\LoyaltyAccount;
use Modules\Loyalty\App\Repositories\Concerns\TenantScopedRepository;

final class LoyaltyAccountRepository extends TenantScopedRepository implements LoyaltyAccountRepositoryInterface
{
    public function model(): string
    {
        return LoyaltyAccount::class;
    }

    public function findByPublicId(int $tenantId, string $publicId, bool $lock = false): ?LoyaltyAccount
    {
        $query = $this->queryForTenant($tenantId)->where('public_id', $publicId);

        /** @var LoyaltyAccount|null $result */
        $result = ($lock ? $query->lockForUpdate() : $query)->first();

        return $result;
    }

    public function findForUserProgram(int $tenantId, int $userId, int $programId, bool $lock = false): ?LoyaltyAccount
    {
        $query = $this->queryForTenant($tenantId)
            ->where('user_id', $userId)
            ->where('loyalty_program_id', $programId);

        /** @var LoyaltyAccount|null $result */
        $result = ($lock ? $query->lockForUpdate() : $query)->first();

        return $result;
    }

    public function lockById(int $tenantId, int $accountId): ?LoyaltyAccount
    {
        /** @var LoyaltyAccount|null $result */
        $result = $this->queryForTenant($tenantId)
            ->whereKey($accountId)
            ->lockForUpdate()
            ->first();

        return $result;
    }
}
