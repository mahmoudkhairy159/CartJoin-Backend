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
}
