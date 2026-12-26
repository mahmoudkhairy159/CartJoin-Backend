<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\Wallet\App\Models\WalletReconciliationCase;

interface WalletReconciliationCaseRepositoryInterface
{
    public function findByPublicId(int $tenantId, string $publicId, bool $lock = false): ?WalletReconciliationCase;

    public function findByDeduplicationKey(int $tenantId, string $key, bool $lock = false): ?WalletReconciliationCase;

    public function platformTenant(string $publicId): ?int;

    public function page(?int $tenantId, array $filters, int $page, int $perPage): LengthAwarePaginator;

    public function timeline(int $tenantId, int $caseId): Collection;

    public function hasBlockingCompensation(int $tenantId, int $caseId): bool;

    public function countBlockingForAccount(int $tenantId, int $accountId): int;
}
