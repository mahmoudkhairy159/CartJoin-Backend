<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Repositories;

use Modules\Wallet\App\Exceptions\WalletIdempotencyConflictException;
use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Wallet\App\Enums\WalletLedgerEntryType;
use Modules\Wallet\App\Models\WalletLedgerEntry;

/**
 * WalletLedgerEntry repository (T031). Append-only; no update/delete methods
 * are exposed — services write via insert/create only.
 */
final class WalletLedgerEntryRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return WalletLedgerEntry::class;
    }

    public function queryForTenant(int $tenantId): Builder
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId);
    }

    public function replayForUpdate(int $tenantId, string $key, string $source): ?WalletLedgerEntry
    {
        $entries = $this->queryForTenant($tenantId)
            ->where(fn ($query) => $query->where('idempotency_key', $key)->orWhere('source_event_key', $source))
            ->orderBy('id')->lockForUpdate()->get();
        if ($entries->count() > 1) {
            throw new WalletIdempotencyConflictException;
        }

        return $entries->first();
    }

    public function findByIdempotencyKey(int $tenantId, string $key): ?WalletLedgerEntry
    {
        /** @var WalletLedgerEntry|null $result */
        $result = $this->queryForTenant($tenantId)->where('idempotency_key', $key)->first();

        return $result;
    }

    public function findBySourceEventKey(int $tenantId, string $key): ?WalletLedgerEntry
    {
        /** @var WalletLedgerEntry|null $result */
        $result = $this->queryForTenant($tenantId)->where('source_event_key', $key)->first();

        return $result;
    }

    /**
     * The single compensation entry for an original entry, if one exists.
     * An entry may be reversed at most once (data model §2).
     */
    public function findCompensationFor(int $tenantId, int $entryId, bool $lock = true): ?WalletLedgerEntry
    {
        /** @var WalletLedgerEntry|null $result */
        $result = $this->queryForTenant($tenantId)
            ->where('reversal_of_entry_id', $entryId)
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->first();

        return $result;
    }

    public function ledgerQueryForAccount(int $tenantId, int $accountId): Builder
    {
        return $this->queryForTenant($tenantId)
            ->where('wallet_account_id', $accountId)
            ->latest('created_at');
    }

    public function sumSignedForAccount(int $tenantId, int $accountId): string
    {
        // Credit values come from the enum so a new entry type cannot silently
        // be treated as a debit by a stale literal list.
        $creditValues = implode(',', WalletLedgerEntryType::creditValues());

        $signed = $this->queryForTenant($tenantId)
            ->where('wallet_account_id', $accountId)
            ->selectRaw("
                SUM(CASE
                    WHEN entry_type IN ({$creditValues}) THEN amount
                    ELSE -amount
                END) AS signed
            ")
            ->value('signed');

        return bcadd((string) ($signed ?? 0), '0', 2);
    }
}
