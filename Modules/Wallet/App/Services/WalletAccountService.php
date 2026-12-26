<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Services;

use App\Support\ApiPagination;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Wallet\App\Contracts\WalletAccountServiceInterface;
use Modules\Wallet\App\Enums\WalletAccountStatus;
use Modules\Wallet\App\Exceptions\WalletNotFoundException;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Repositories\WalletAccountRepository;
use Modules\Wallet\App\Repositories\WalletLedgerEntryRepository;

/**
 * Wallet account read/lifecycle service (T050).
 *
 * Implements lazy tenant/user/currency account creation and scoped reads.
 * Wrong tenant/owner reads return 404 (anti-enumeration).
 */
final class WalletAccountService implements WalletAccountServiceInterface
{
    public function __construct(
        private readonly WalletAccountRepository $accounts,
        private readonly WalletLedgerEntryRepository $ledger,
    ) {}

    public function ownAccounts(int $tenantId, int $userId, array $filters = []): array
    {
        $perPage = $this->perPage($filters);
        $page = max(1, (int) ($filters['page'] ?? 1));

        $query = $this->accounts->queryForTenant($tenantId)
            ->where('user_id', $userId)
            ->filter(array_filter([
                'search' => $filters['search'] ?? null,
                'status' => $filters['status'] ?? null,
            ], static fn ($value) => $value !== null && $value !== ''))
            ->when($filters['currency_id'] ?? null, fn ($q, $c) => $q->where('currency_id', (int) $c))
            ->with('currency')
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [WalletAccountStatus::ACTIVE->value])
            ->latest('last_activity_at')
            ->orderBy('id');

        $paginator = $query->paginate(ApiPagination::limit($perPage), ['*'], 'page', $page);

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
        $recent = $this->ledger->ledgerQueryForAccount($tenantId, $account->id)->limit(5)->get();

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
        $perPage = $this->perPage($filters);
        $query = $this->accounts->accountQueryForTenant($tenantId)
            ->when($filters['currency_id'] ?? null, fn ($q, $c) => $q->where('currency_id', (int) $c))
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', (int) $s))
            ->when($filters['search'] ?? null, function ($q, $search): void {
                $q->whereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%"));
            })
            ->with(['user' => fn ($q) => $q->where('tenant_id', $tenantId), 'currency'])
            ->latest('last_activity_at');

        $paginator = $query->paginate(ApiPagination::limit($perPage), ['*'], 'page', max(1, (int) ($filters['page'] ?? 1)));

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

        $account->load(['user' => fn ($q) => $q->where('tenant_id', $tenantId), 'currency']);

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

                return (int) WalletAccount::query()->create([
                    'public_id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'user_id' => $userId,
                    'currency_id' => $currencyId,
                    'balance' => '0.00',
                    'held_balance' => '0.00',
                    'status' => WalletAccountStatus::ACTIVE->value,
                    'lock_version' => 0,
                    'last_activity_at' => now(),
                ])->id;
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
        $perPage = $this->perPage($filters);
        $query = $this->ledger->ledgerQueryForAccount($tenantId, $accountId)
            ->when($filters['entry_type'] ?? null, fn ($q, $t) => $q->where('entry_type', (int) $t))
            ->when($filters['date_from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', $d))
            ->when($filters['date_to'] ?? null, fn ($q, $d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $d)
                ? $q->whereDate('created_at', '<=', $d) : $q->where('created_at', '<=', $d));

        $paginator = $query->paginate(ApiPagination::limit($perPage), ['*'], 'page', max(1, (int) ($filters['page'] ?? 1)));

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
        return min(100, max(1, (int) ($filters['per_page'] ?? 15)));
    }
}
