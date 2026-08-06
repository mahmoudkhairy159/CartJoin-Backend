<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Wallet\App\Contracts\WalletLedgerServiceInterface;
use Modules\Wallet\App\DTOs\Ledger\CreditWalletData;
use Modules\Wallet\App\DTOs\Ledger\DebitWalletData;
use Modules\Wallet\App\DTOs\Ledger\ReverseWalletEntryData;
use Modules\Wallet\App\Enums\WalletLedgerEntryType;
use Modules\Wallet\App\Events\WalletCredited;
use Modules\Wallet\App\Events\WalletDebited;
use Modules\Wallet\App\Exceptions\WalletIdempotencyConflictException;
use Modules\Wallet\App\Exceptions\WalletNotFoundException;
use Modules\Wallet\App\Exceptions\WalletStateConflictException;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Models\WalletLedgerEntry;
use Modules\Wallet\App\Repositories\WalletAccountRepository;
use Modules\Wallet\App\Repositories\WalletLedgerEntryRepository;
use Modules\Wallet\App\Support\Money;

/**
 * The sole posted-balance writer (T051).
 *
 * Every credit/debit/reversal runs in one transaction with deadlock retry,
 * double-checked idempotency (by idempotency_key AND source_event_key),
 * account row locking, bcmath balance math, immutable ledger insert, atomic
 * projection update, audit, and after-commit event dispatch.
 */
final class WalletLedgerService implements WalletLedgerServiceInterface
{
    public function __construct(
        private readonly WalletLedgerEntryRepository $ledger,
        private readonly WalletAccountRepository $accounts,
        private readonly WalletAuditService $audit,
    ) {}

    public function credit(CreditWalletData $data): WalletLedgerEntry
    {
        return $this->post($data->tenantId, $data->walletAccountId, $data->currencyId, $data->amount, $data->entryType, $data, isCredit: true);
    }

    public function debit(DebitWalletData $data): WalletLedgerEntry
    {
        return $this->post($data->tenantId, $data->walletAccountId, $data->currencyId, $data->amount, $data->entryType, $data, isCredit: false);
    }

    public function reverse(ReverseWalletEntryData $data): WalletLedgerEntry
    {
        return DB::transaction(function () use ($data): WalletLedgerEntry {
            $original = $this->ledger->queryForTenant($data->tenantId)->whereKey($data->entryId)->lockForUpdate()->first();
            if ($original === null) {
                throw new WalletNotFoundException();
            }

            // Idempotency: a replay returns the original compensation if present.
            $existing = $this->ledger->findBySourceEventKey($data->tenantId, $data->sourceEventKey)
                ?? $this->ledger->findByIdempotencyKey($data->tenantId, $data->idempotencyKey);
            if ($existing !== null) {
                return $existing;
            }

            $account = $this->accounts->lockById($data->tenantId, (int) $original->wallet_account_id);
            if ($account === null) {
                throw new WalletNotFoundException();
            }

            $isCreditOriginal = $original->entry_type->isCredit();
            $compensationType = $isCreditOriginal ? WalletLedgerEntryType::REVERSAL_DEBIT : WalletLedgerEntryType::REVERSAL_CREDIT;
            $before = (string) $account->balance;
            $amount = (string) $original->amount;
            $after = $isCreditOriginal ? Money::sub($before, $amount) : Money::add($before, $amount);

            if (Money::lt($after, Money::zero())) {
                // A reversal that would go negative on a debit-reversal — defer to recovery.
                throw WalletStateConflictException::forCode('wallet-recovery-required', 'wallet::app.wallet-recovery-required');
            }

            $entry = $this->writeEntry(
                tenantId: $data->tenantId,
                account: $account,
                currencyId: (int) $original->currency_id,
                type: $compensationType,
                amount: $amount,
                before: $before,
                after: $after,
                idempotencyKey: $data->idempotencyKey,
                sourceEventKey: $data->sourceEventKey,
                payloadHash: $data->payloadHash,
                reversalOfEntryId: $original->id,
                actorType: $data->actorType,
                actorId: $data->actorId,
                reasonCode: $data->reasonCode,
                description: $data->description,
                correlationId: $data->correlationId,
            );

            $this->audit->record(
                tenantId: $data->tenantId,
                action: 'wallet.ledger.reverse',
                outcome: \Modules\Wallet\App\Enums\WalletAuditOutcome::SUCCEEDED,
                walletAccountId: (int) $account->id,
                sourceEventKey: $data->sourceEventKey,
                idempotencyKey: $data->idempotencyKey,
                correlationId: $data->correlationId,
                amount: $amount,
                currencyId: (int) $original->currency_id,
            );

            return $entry;
        }, 3);
    }

    /**
     * Core posting path shared by credit() and debit().
     *
     * @param CreditWalletData|DebitWalletData $data
     */
    private function post(int $tenantId, int $accountId, int $currencyId, string $amount, WalletLedgerEntryType $type, object $data, bool $isCredit): WalletLedgerEntry
    {
        return DB::transaction(function () use ($tenantId, $accountId, $currencyId, $amount, $type, $data, $isCredit): WalletLedgerEntry {
            // Fast-path idempotency check (pre-lock).
            $existing = $this->ledger->findByIdempotencyKey($tenantId, $data->idempotencyKey)
                ?? $this->ledger->findBySourceEventKey($tenantId, $data->sourceEventKey);
            if ($existing !== null) {
                $this->assertSameMutation($existing, $accountId, $type, $amount);

                return $existing;
            }

            // Lock the account row.
            $account = $this->accounts->lockById($tenantId, $accountId);
            if ($account === null) {
                throw new WalletNotFoundException();
            }

            if ((int) $account->currency_id !== $currencyId) {
                throw WalletStateConflictException::forCode('wallet-currency-mismatch', 'wallet::app.wallet-currency-mismatch');
            }

            // Re-check idempotency after acquiring the lock.
            $existing = $this->ledger->findByIdempotencyKey($tenantId, $data->idempotencyKey)
                ?? $this->ledger->findBySourceEventKey($tenantId, $data->sourceEventKey);
            if ($existing !== null) {
                $this->assertSameMutation($existing, $accountId, $type, $amount);

                return $existing;
            }

            $before = (string) $account->balance;
            $after = $isCredit ? Money::add($before, $amount) : Money::sub($before, $amount);

            if (! $isCredit && Money::lt($after, Money::zero())) {
                throw WalletStateConflictException::forCode('wallet-insufficient-available-balance', 'wallet::app.wallet-insufficient-available-balance');
            }

            $entry = $this->writeEntry(
                tenantId: $tenantId,
                account: $account,
                currencyId: $currencyId,
                type: $type,
                amount: $amount,
                before: $before,
                after: $after,
                idempotencyKey: $data->idempotencyKey,
                sourceEventKey: $data->sourceEventKey,
                payloadHash: $data->payloadHash,
                reversalOfEntryId: $data->reversalOfEntryId ?? null,
                actorType: $data->actorType ?? null,
                actorId: $data->actorId ?? null,
                reasonCode: $data->reasonCode ?? null,
                description: $data->description ?? null,
                sourceType: $data->sourceType ?? null,
                sourceId: $data->sourceId ?? null,
                sourceLineKey: $data->sourceLineKey ?? null,
                metadata: $data->metadata ?? null,
                correlationId: $data->correlationId ?? null,
            );

            // Atomic projection update — increments lock_version.
            \Modules\Wallet\App\Models\WalletAccount::query()
                ->where('tenant_id', $tenantId)
                ->whereKey($accountId)
                ->update([
                    'balance' => $after,
                    'lock_version' => DB::raw('lock_version + 1'),
                    'last_activity_at' => now(),
                ]);

            $this->audit->record(
                tenantId: $tenantId,
                action: $isCredit ? 'wallet.ledger.credit' : 'wallet.ledger.debit',
                outcome: \Modules\Wallet\App\Enums\WalletAuditOutcome::SUCCEEDED,
                walletAccountId: $accountId,
                sourceEventKey: $data->sourceEventKey,
                idempotencyKey: $data->idempotencyKey,
                correlationId: $data->correlationId ?? null,
                amount: $amount,
                currencyId: $currencyId,
            );

            DB::afterCommit(function () use ($tenantId, $accountId, $entry, $isCredit): void {
                event($isCredit
                    ? new WalletCredited($tenantId, (string) $entry->public_id, $entry->source_event_key, now(), [])
                    : new WalletDebited($tenantId, (string) $entry->public_id, $entry->source_event_key, now(), []));
            });

            return $entry;
        }, 3);
    }

    private function writeEntry(
        int $tenantId,
        WalletAccount $account,
        int $currencyId,
        WalletLedgerEntryType $type,
        string $amount,
        string $before,
        string $after,
        string $idempotencyKey,
        string $sourceEventKey,
        string $payloadHash,
        ?int $reversalOfEntryId,
        ?string $actorType,
        ?int $actorId,
        ?string $reasonCode,
        ?string $description,
        ?string $sourceType = null,
        ?int $sourceId = null,
        ?string $sourceLineKey = null,
        ?array $metadata = null,
        ?string $correlationId = null,
    ): WalletLedgerEntry {
        return WalletLedgerEntry::query()->create([
            'public_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'wallet_account_id' => $account->id,
            'currency_id' => $currencyId,
            'entry_type' => $type->value,
            'amount' => $amount,
            'balance_before' => $before,
            'balance_after' => $after,
            'idempotency_key' => $idempotencyKey,
            'source_event_key' => $sourceEventKey,
            'payload_hash' => $payloadHash,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'source_line_key' => $sourceLineKey,
            'reversal_of_entry_id' => $reversalOfEntryId,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'reason_code' => $reasonCode,
            'description' => $description,
            'metadata' => $metadata,
            'correlation_id' => $correlationId,
            'effective_at' => now(),
            'created_at' => now(),
        ]);
    }

    /**
     * A replay must reuse the same key with the same canonical payload.
     * A different account/type/amount signals a genuine conflict, not a retry.
     */
    private function assertSameMutation(WalletLedgerEntry $existing, int $accountId, WalletLedgerEntryType $type, string $amount): void
    {
        if ((int) $existing->wallet_account_id !== $accountId
            || $existing->entry_type !== $type
            || Money::ne((string) $existing->amount, $amount)) {
            throw new WalletIdempotencyConflictException();
        }
    }
}
