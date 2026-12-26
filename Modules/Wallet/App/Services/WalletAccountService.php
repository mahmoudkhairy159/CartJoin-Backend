<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Services;

use App\Support\ApiPagination;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\App\Contracts\WalletAccountRepositoryInterface;
use Modules\Wallet\App\Contracts\WalletAccountServiceInterface;
use Modules\Wallet\App\Contracts\WalletLedgerEntryRepositoryInterface;
use Modules\Wallet\App\Exceptions\WalletNotFoundException;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Queries\WalletCustomerScope;

/**
 * Wallet account read/lifecycle service (T050).
 *
 * Implements lazy tenant/user/currency account creation and scoped reads.
 * Wrong tenant/owner reads return 404 (anti-enumeration).
 */
final class WalletAccountService implements WalletAccountServiceInterface
{
    public function __construct(
        private readonly WalletAccountRepositoryInterface $accounts,
        private readonly WalletLedgerEntryRepositoryInterface $ledger,
    ) {}

    public function ownAccounts(int $tenantId, int $userId, array $filters = []): array
    {
        $paginator = $this->accounts->customerPage($tenantId, $userId, $filters, $this->perPage($filters), max(1, (int) ($filters['page'] ?? 1)));

        return [
            'items' => $paginator->getCollection()->map(fn (WalletAccount $a) => $this->serializeAccount($a))->all(),
            'pagination' => ApiPagination::metadata($paginator),
        ];
    }

    public function ownAccount(int $tenantId, int $userId, string $publicId): array
    {
        $account = $this->accounts->findForUser($tenantId, $userId, $publicId);
        if ($account === null) {
            throw new WalletNotFoundException;
        }

        $account->load('currency');
        $recent = $this->ledger->recent($tenantId, $account->id, 5);

        return [
            'account' => $this->serializeAccount($account),
            'recent_entries' => $recent->map(fn ($e) => $this->serializeEntry($e))->all(),
        ];
    }

    public function assertLedgerVisible(int $tenantId, string $publicId, ?int $userId = null): void
    {
        $this->ledgerAccount($tenantId, $publicId, $userId);
    }

    private function ledgerAccount(int $tenantId, string $publicId, ?int $userId): WalletAccount
    {
        $account = $userId === null
            ? $this->accounts->findByPublicId($tenantId, $publicId)
            : $this->accounts->findForUser($tenantId, $userId, $publicId);

        return $account ?? throw new WalletNotFoundException;
    }

    public function ownLedger(int $tenantId, int $userId, string $publicId, array $filters = []): array
    {
        $account = $this->ledgerAccount($tenantId, $publicId, $userId);

        return $this->ledgerPaginated($tenantId, $account->id, $filters);
    }

    public function listAccounts(int $tenantId, array $filters = []): array
    {
        $paginator = $this->accounts->tenantPage($tenantId, $filters, $this->perPage($filters), max(1, (int) ($filters['page'] ?? 1)));

        return [
            'items' => $paginator->getCollection()->map(fn (WalletAccount $a) => $this->serializeAccount($a, withUser: true))->all(),
            'pagination' => ApiPagination::metadata($paginator),
        ];
    }

    public function showAccount(int $tenantId, string $publicId): array
    {
        $account = $this->accounts->findByPublicId($tenantId, $publicId);
        if ($account === null) {
            throw new WalletNotFoundException;
        }

        $account->load(['user' => WalletCustomerScope::forTenant($tenantId), 'currency']);

        return ['account' => $this->serializeAccount($account, withUser: true)];
    }

    public function showLedger(int $tenantId, string $publicId, array $filters = []): array
    {
        $account = $this->ledgerAccount($tenantId, $publicId, null);

        return $this->ledgerPaginated($tenantId, $account->id, $filters);
    }

    /**
     * Resolve or lazily create an account for trusted context.
     * Used by internal services (ledger/checkout/refund). Creates at most one
     * account per tenant/user/currency under a transaction.
     */
    public function resolveOrCreate(int $tenantId, int $userId, int $currencyId): int
    {
        $existing = $this->accounts->findForUserCurrency($tenantId, $userId, $currencyId);
        if ($existing !== null) {
            return $existing->id;
        }

        try {
            return DB::transaction(function () use ($tenantId, $userId, $currencyId): int {
                $account = $this->accounts->findForUserCurrency($tenantId, $userId, $currencyId, lock: true);
                if ($account !== null) {
                    return $account->id;
                }

                return $this->accounts->openAccount($tenantId, $userId, $currencyId);
            }, 3);
        } catch (QueryException $exception) {
            // The unique tenant/user/currency key resolves a concurrent first-create race.
            $account = $this->accounts->findForUserCurrency($tenantId, $userId, $currencyId);
            if ($account !== null) {
                return (int) $account->id;
            }

            throw $exception;
        }
    }

    /**
     * Resolve the numeric id + currency of an account by its public id.
     *
     * @return array{id: int, currency_id: int, user_id: int}
     */
    public function resolveAccountByPublicId(int $tenantId, string $publicId): array
    {
        $account = $this->accounts->findByPublicId($tenantId, $publicId);
        if ($account === null) {
            throw new WalletNotFoundException;
        }

        return [
            'id' => (int) $account->id,
            'currency_id' => (int) $account->currency_id,
            'user_id' => (int) $account->user_id,
        ];
    }

    /**
     * Paginated ledger for one account (shared by user/tenant surfaces).
     */
    private function ledgerPaginated(int $tenantId, int $accountId, array $filters): array
    {
        $paginator = $this->ledger->page($tenantId, $accountId, $filters, $this->perPage($filters), max(1, (int) ($filters['page'] ?? 1)));

        return [
            'items' => $paginator->getCollection()->map(fn ($e) => $this->serializeEntry($e))->all(),
            'pagination' => ApiPagination::metadata($paginator),
        ];
    }

    private function serializeAccount(WalletAccount $account, bool $withUser = false): array
    {
        $data = [
            'public_id' => (string) $account->public_id,
            'currency' => $account->currency ? [
                'id' => (int) $account->currency->id,
                'code' => (string) $account->currency->code,
            ] : null,
            'posted_balance' => (string) $account->balance,
            'held_balance' => (string) $account->held_balance,
            'available_balance' => bcsub((string) $account->balance, (string) $account->held_balance, 2),
            'status' => $this->serializeStatus($account->status),
            'last_activity_at' => $account->last_activity_at?->toIso8601String(),
        ];

        if ($withUser) {
            $data['compliance_frozen_at'] = $account->compliance_frozen_at;
            $data['tenant_frozen_at'] = $account->tenant_frozen_at;
        }

        if ($withUser && $account->user) {
            $data['user'] = [
                'id' => (int) $account->user->id,
                'name' => (string) $account->user->name,
                'email' => (string) $account->user->email,
            ];
        }

        return $data;
    }

    private function serializeEntry($entry): array
    {
        $type = $entry->entry_type;

        return [
            'public_id' => (string) $entry->public_id,
            'entry_type' => $this->serializeStatus($type),
            'direction' => $type->isCredit() ? 'credit' : 'debit',
            'amount' => (string) $entry->amount,
            'balance_after' => (string) $entry->balance_after,
            'description' => $entry->description ?? null,
            'effective_at' => $entry->effective_at?->toIso8601String(),
            'created_at' => $entry->created_at?->toIso8601String(),
        ];
    }

    private function serializeStatus(\BackedEnum $enum): array
    {
        return [
            'value' => $enum->value,
            'name' => $enum->name,
            'label' => $enum->label(),
        ];
    }

    private function perPage(array $filters): int
    {
        return ApiPagination::limit($filters['per_page'] ?? 15);
    }
}
