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

    public function openCase(int $tenantId, array $attributes): WalletReconciliationCase;

    public function updateCase(WalletReconciliationCase $record, array $changes): void;

    public function lockTenant(int $tenantId): void;

    public function recordEvent(WalletReconciliationCase $case, string $action, array $facts, ?int $actor, ?string $key, ?string $hash): void;

    public function eventByKey(int $tenantId, string $key): ?object;

    public function ownsAssignee(int $tenantId, int $assignee): bool;

    public function hasPendingCompensation(int $tenantId, int $caseId): bool;

    public function compensationLedgerEntry(int $tenantId, int $caseId, int $accountId): ?int;
}
