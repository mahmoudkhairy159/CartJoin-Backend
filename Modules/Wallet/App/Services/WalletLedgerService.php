<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Services;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Wallet\App\Contracts\WalletAccountRepositoryInterface;
use Modules\Wallet\App\Contracts\WalletLedgerEntryRepositoryInterface;
use Modules\Wallet\App\Contracts\WalletLedgerServiceInterface;
use Modules\Wallet\App\DTOs\Ledger\CreditWalletData;
use Modules\Wallet\App\DTOs\Ledger\DebitWalletData;
use Modules\Wallet\App\DTOs\Ledger\ReverseWalletEntryData;
use Modules\Wallet\App\Enums\WalletAccountStatus;
use Modules\Wallet\App\Enums\WalletAuditOutcome;
use Modules\Wallet\App\Enums\WalletLedgerEntryType;
use Modules\Wallet\App\Events\WalletCredited;
use Modules\Wallet\App\Events\WalletDebited;
use Modules\Wallet\App\Exceptions\WalletIdempotencyConflictException;
use Modules\Wallet\App\Exceptions\WalletInvalidAmountException;
use Modules\Wallet\App\Exceptions\WalletNotFoundException;
use Modules\Wallet\App\Exceptions\WalletStateConflictException;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Models\WalletLedgerEntry;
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
        private readonly WalletLedgerEntryRepositoryInterface $ledger,
        private readonly WalletAccountRepositoryInterface $accounts,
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
        return $this->writeTransaction(function () use ($data): WalletLedgerEntry {
            $original = $this->ledger->findEntry($data->tenantId, $data->entryId);
            if ($original === null) {
                throw new WalletNotFoundException;
            }

            $account = $this->accounts->lockById($data->tenantId, (int) $original->wallet_account_id);
            if ($account === null) {
                throw new WalletNotFoundException;
            }

            // Idempotency: a replay returns the original compensation if present.
            $existing = $this->ledger->replayForUpdate($data->tenantId, $data->idempotencyKey, $data->sourceEventKey);
            if ($existing !== null) {
                if ((int) $existing->reversal_of_entry_id !== $data->entryId) {
                    throw new WalletIdempotencyConflictException;
                }
                $this->assertSameMutation(
                    $existing,
                    (int) $original->wallet_account_id,
                    $original->entry_type->isCredit()
                        ? WalletLedgerEntryType::REVERSAL_DEBIT
                        : WalletLedgerEntryType::REVERSAL_CREDIT,
                    (string) $original->amount,
                    $data->payloadHash,
                );

                return $existing;
            }

            // These producers own matching order allocations, refund effects, or grant journals.
            if (in_array($original->entry_type, [
                WalletLedgerEntryType::CHECKOUT_DEBIT,
                WalletLedgerEntryType::REFUND_CREDIT,
                WalletLedgerEntryType::REFUND_RESTORATION_CREDIT,
                WalletLedgerEntryType::CASHBACK_CREDIT,
                WalletLedgerEntryType::CASHBACK_REVERSAL_DEBIT,
            ], true)) {
                throw WalletStateConflictException::forCode('wallet-recovery-required', 'wallet::app.wallet-recovery-required');
            }

            // An entry may carry at most ONE compensation (data model §2). Without
            // this guard a second reverse() using a different idempotency/source
            // key would compensate the same entry twice and move real value.
            $priorCompensation = $this->ledger->findCompensationFor($data->tenantId, (int) $original->id);
            if ($priorCompensation !== null) {
                throw WalletStateConflictException::forCode('wallet-entry-already-reversed', 'wallet::app.wallet-entry-already-reversed');
            }

            $isCreditOriginal = $original->entry_type->isCredit();
            $compensationType = $isCreditOriginal ? WalletLedgerEntryType::REVERSAL_DEBIT : WalletLedgerEntryType::REVERSAL_CREDIT;
            $before = (string) $account->balance;
            $amount = (string) $original->amount;
            $after = $isCreditOriginal ? Money::sub($before, $amount) : Money::add($before, $amount);

            if ($compensationType->isCredit()
                ? ! $account->status->allowsCredits()
                : $account->status->blocksNewOutgoing()) {
                throw WalletStateConflictException::forCode('wallet-recovery-required', 'wallet::app.wallet-recovery-required');
            }
            if (! Money::isValidAmount($after)
                || ($compensationType->isDebit() && Money::gt($amount, (string) $account->available_balance))) {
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

            WalletAccount::query()
                ->where('tenant_id', $data->tenantId)
                ->whereKey($account->id)
                ->update([
                    'balance' => $after,
                    'lock_version' => DB::raw('lock_version + 1'),
                    'last_activity_at' => now(),
                ]);

            $this->audit->record(
                tenantId: $data->tenantId,
                action: 'wallet.ledger.reverse',
                outcome: WalletAuditOutcome::SUCCEEDED,
                walletAccountId: (int) $account->id,
                sourceEventKey: $data->sourceEventKey,
                idempotencyKey: $data->idempotencyKey,
                correlationId: $data->correlationId,
                amount: $amount,
                currencyId: (int) $original->currency_id,
            );

            DB::afterCommit(function () use ($data, $entry, $compensationType): void {
                event($compensationType->isCredit()
                    ? new WalletCredited($data->tenantId, (string) $entry->public_id, $entry->source_event_key, now(), [])
                    : new WalletDebited($data->tenantId, (string) $entry->public_id, $entry->source_event_key, now(), []));
            });

            return $entry;
        });
    }

    /**
     * Core posting path shared by credit() and debit().
     *
     * @param  CreditWalletData|DebitWalletData  $data
     */
    private function post(int $tenantId, int $accountId, int $currencyId, string $amount, WalletLedgerEntryType $type, object $data, bool $isCredit): WalletLedgerEntry
    {
        if (! Money::isValidPositiveAmount($amount)) {
            throw new WalletInvalidAmountException;
        }

        if ($type->isCredit() !== $isCredit) {
            throw WalletStateConflictException::forCode('wallet-entry-direction-mismatch', 'wallet::app.wallet-entry-direction-mismatch');
        }

        $amount = Money::normalize($amount);

        return $this->writeTransaction(function () use ($tenantId, $accountId, $currencyId, $amount, $type, $data, $isCredit): WalletLedgerEntry {
            // Lock the account row.
            $account = $this->accounts->lockById($tenantId, $accountId);
            if ($account === null) {
                throw new WalletNotFoundException;
            }

            if ((int) $account->currency_id !== $currencyId) {
                throw WalletStateConflictException::forCode('wallet-currency-mismatch', 'wallet::app.wallet-currency-mismatch');
            }
            // Read the winning receipt under the account lock, including after a freeze.
            $existing = $this->ledger->replayForUpdate($tenantId, $data->idempotencyKey, $data->sourceEventKey);
            if ($existing !== null) {
                $this->assertSameMutation($existing, $accountId, $type, $amount, $data->payloadHash);

                return $existing;
            }

            if ($data->reversalOfEntryId !== null || in_array($type, [WalletLedgerEntryType::REVERSAL_DEBIT, WalletLedgerEntryType::REVERSAL_CREDIT], true)) {
                throw WalletStateConflictException::forCode('wallet-recovery-required', 'wallet::app.wallet-recovery-required');
            }
            $frozenCreditAllowed = $account->status === WalletAccountStatus::FROZEN
                && in_array($type, [
                    WalletLedgerEntryType::REFUND_CREDIT,
                    WalletLedgerEntryType::REFUND_RESTORATION_CREDIT,
                    WalletLedgerEntryType::MANUAL_CREDIT,
                    WalletLedgerEntryType::REVERSAL_CREDIT,
                ], true);
            $captureReserved = $type === WalletLedgerEntryType::CHECKOUT_DEBIT
                && ($data->mayConsumeHeldBalance ?? false)
                && in_array($account->status, [WalletAccountStatus::FROZEN, WalletAccountStatus::CLOSING], true)
                && $account->compliance_frozen_at === null
                && $data->sourceType === 'order' && $data->sourceId !== null
                && $this->accounts->hasReservedCheckoutDebit($tenantId, $accountId, (int) $data->sourceId, $currencyId, $amount);
            if ($isCredit
                ? (! $account->status->allowsCredits() || ($account->status === WalletAccountStatus::FROZEN && ! $frozenCreditAllowed))
                : ($account->status->blocksNewOutgoing() && ! $captureReserved)) {
                throw WalletStateConflictException::forCode('wallet-state-conflict', 'wallet::app.wallet-state-conflict');
            }

            $before = (string) $account->balance;
            $after = $isCredit ? Money::add($before, $amount) : Money::sub($before, $amount);

            $availableBefore = (string) $account->available_balance;
            if ($isCredit && ! Money::isValidAmount($after)) {
                throw new WalletInvalidAmountException;
            }
            if (! $isCredit && Money::gt($amount, $availableBefore)) {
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
            WalletAccount::query()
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
                outcome: WalletAuditOutcome::SUCCEEDED,
                walletAccountId: $accountId,
                sourceEventKey: $data->sourceEventKey,
                idempotencyKey: $data->idempotencyKey,
                correlationId: $data->correlationId ?? null,
                amount: $amount,
                currencyId: $currencyId,
            );

            DB::afterCommit(function () use ($tenantId, $entry, $isCredit): void {
                event($isCredit
                    ? new WalletCredited($tenantId, (string) $entry->public_id, $entry->source_event_key, now(), [])
                    : new WalletDebited($tenantId, (string) $entry->public_id, $entry->source_event_key, now(), []));
            });

            return $entry;
        });
    }

    private function writeTransaction(callable $operation): WalletLedgerEntry
    {
        try {
            return DB::transaction($operation, 3);
        } catch (UniqueConstraintViolationException) {
            // Two accounts can contend for one tenant-wide source key. Read the committed
            // winner under the ordinary transaction rules and validate the entire mutation.
            return DB::transaction($operation, 3);
        }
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
    private function assertSameMutation(WalletLedgerEntry $existing, int $accountId, WalletLedgerEntryType $type, string $amount, string $payloadHash): void
    {
        if ((int) $existing->wallet_account_id !== $accountId
            || $existing->entry_type !== $type
            || Money::ne((string) $existing->amount, $amount)
            || ! hash_equals((string) $existing->payload_hash, $payloadHash)) {
            throw new WalletIdempotencyConflictException;
        }
    }
}
