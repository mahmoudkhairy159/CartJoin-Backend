<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Contracts;

/**
 * Wallet account read/lifecycle service (T039).
 *
 * Owns lazy tenant/user/currency account creation and scoped reads.
 */
interface WalletAccountServiceInterface
{
    /**
     * List the authenticated customer's own accounts for the resolved tenant.
     *
     * @return array{items: array, pagination: array}
     */
    public function ownAccounts(int $tenantId, int $userId, array $filters = []): array;

    /**
     * Show one of the customer's own accounts (wrong tenant/user → 404).
     */
    public function ownAccount(int $tenantId, int $userId, string $publicId): array;

    public function assertLedgerVisible(int $tenantId, string $publicId, ?int $userId = null): void;

    /**
     * Paginated semantic ledger history for one of the customer's accounts.
     *
     * @return array{items: array, pagination: array}
     */
    public function ownLedger(int $tenantId, int $userId, string $publicId, array $filters = []): array;

    /**
     * List tenant accounts (tenant staff surface).
     *
     * @return array{items: array, pagination: array}
     */
    public function listAccounts(int $tenantId, array $filters = []): array;

    /**
     * Show one account (wrong tenant → 404).
     */
    public function showAccount(int $tenantId, string $publicId): array;

    /**
     * Show account ledger (tenant staff surface).
     *
     * @return array{items: array, pagination: array}
     */
    public function showLedger(int $tenantId, string $publicId, array $filters = []): array;

    /**
     * Resolve or lazily create an account for trusted context. Used by
     * internal services (ledger/checkout/refund).
     */
    public function resolveOrCreate(int $tenantId, int $userId, int $currencyId): int;

    /**
     * Resolve the numeric id + currency of an account by its public id within
     * a tenant. Used by sibling services/controllers that need the FK.
     *
     * @return array{id: int, currency_id: int, user_id: int}
     */
    public function resolveAccountByPublicId(int $tenantId, string $publicId): array;
}
