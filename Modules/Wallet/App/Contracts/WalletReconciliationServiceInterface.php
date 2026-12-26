<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

use Modules\Wallet\App\Models\WalletReconciliationCase;

interface WalletReconciliationServiceInterface
{
    public function reconcileTenant(int $tenantId): array;

    public function reconcileAccount(int $tenantId, int $accountId): bool;

    public function checkAccount(int $tenantId, int $accountId): array;

    public function recordMissingOwner(int $tenant, string $table, int $id): string;

    public function checkUnownedSources(int $tenant, int $cursor, int $limit): array;

    public function openRecoveryCase(int $tenantId, int $accountId, string $deduplicationKey, array $evidence): string;

    public function recordEvent(WalletReconciliationCase $case, string $action, array $facts, ?int $actor = null, ?string $key = null, ?string $hash = null): void;
}
