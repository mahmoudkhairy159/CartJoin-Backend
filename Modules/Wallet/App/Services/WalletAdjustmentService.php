<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Wallet\App\Contracts\WalletAdjustmentServiceInterface;
use Modules\Wallet\App\Contracts\WalletLedgerServiceInterface;
use Modules\Wallet\App\DTOs\Adjustment\CreateWalletAdjustmentData;
use Modules\Wallet\App\DTOs\Adjustment\DecideWalletAdjustmentData;
use Modules\Wallet\App\DTOs\Ledger\CreditWalletData;
use Modules\Wallet\App\DTOs\Ledger\DebitWalletData;
use Modules\Wallet\App\Enums\WalletAdjustmentStatus;
use Modules\Wallet\App\Enums\WalletAuditOutcome;
use Modules\Wallet\App\Enums\WalletLedgerEntryType;
use Modules\Wallet\App\Events\WalletAdjustmentPosted;
use Modules\Wallet\App\Exceptions\WalletIdempotencyConflictException;
use Modules\Wallet\App\Exceptions\WalletInvalidAmountException;
use Modules\Wallet\App\Exceptions\WalletNotFoundException;
use Modules\Wallet\App\Exceptions\WalletSelfApprovalForbiddenException;
use Modules\Wallet\App\Exceptions\WalletStateConflictException;
use Modules\Wallet\App\Models\WalletAdjustmentRequest;
use Modules\Wallet\App\Repositories\WalletAccountRepository;
use Modules\Wallet\App\Repositories\WalletAdjustmentRequestRepository;
use Modules\Wallet\App\Support\Money;
use Modules\Wallet\App\Support\SourceEventKeyBuilder;

/**
 * Maker-checker manual adjustment service (T100–T101 / US4).
 *
 * Requester and decider are trusted context. Self-approval is forbidden.
 * Approval + posting occur under one outer transaction.
 */
final class WalletAdjustmentService implements WalletAdjustmentServiceInterface
{
    public function __construct(
        private readonly WalletAdjustmentRequestRepository $adjustments,
        private readonly WalletAccountRepository $accounts,
        private readonly WalletLedgerServiceInterface $ledger,
        private readonly WalletAuditService $audit,
    ) {}

    public function request(CreateWalletAdjustmentData $data): WalletAdjustmentRequest
    {
        return DB::transaction(function () use ($data): WalletAdjustmentRequest {
            // Idempotency: a replay returns the original request.
            $existing = $this->adjustments->findByIdempotencyKey($data->tenantId, $data->idempotencyKey);
            if ($existing !== null) {
                if (! hash_equals((string) $existing->payload_hash, $data->payloadHash)) {
                    throw new WalletIdempotencyConflictException;
                }

                return $existing;
            }

            if (! Money::isValidPositiveAmount($data->amount)) {
                throw new WalletInvalidAmountException;
            }

            $account = $this->accounts->lockById($data->tenantId, $data->walletAccountId);
            if ($account === null) {
                throw new WalletNotFoundException;
            }
            if ((int) $account->currency_id !== $data->currencyId) {
                throw WalletInvalidAmountException::forCurrency();
            }

            $adjustment = WalletAdjustmentRequest::query()->create([
                'public_id' => (string) Str::uuid(),
                'tenant_id' => $data->tenantId,
                'wallet_account_id' => $data->walletAccountId,
                'currency_id' => $data->currencyId,
                'direction' => $data->direction->value,
                'amount' => $data->amount,
                'status' => WalletAdjustmentStatus::PENDING->value,
                'reason_code' => $data->reasonCode,
                'note' => $data->note,
                'evidence_path' => $data->evidencePath,
                'idempotency_key' => $data->idempotencyKey,
                'payload_hash' => $data->payloadHash,
                'requested_by_type' => $data->requestedByType,
                'requested_by_id' => $data->requestedById,
                'requested_at' => now(),
                'expires_at' => $data->expiresAt ?? now()->addHours((int) config('wallet.adjustment_expiry_hours', 72)),
            ]);

            $this->audit->record(
                tenantId: $data->tenantId,
                action: 'wallet.adjustment.request',
                outcome: WalletAuditOutcome::SUCCEEDED,
                walletAccountId: (int) $account->id,
                actorType: $data->requestedByType,
                actorId: $data->requestedById,
                idempotencyKey: $data->idempotencyKey,
                amount: Money::normalize($data->amount),
                currencyId: $data->currencyId,
            );

            return $adjustment;
        }, 3);
    }

    public function approve(DecideWalletAdjustmentData $data): WalletAdjustmentRequest
    {
        // Persisting the EXPIRED terminal transition and signalling rejection
        // to the caller cannot share one transaction: throwing inside
        // DB::transaction() rolls back everything committed in that closure,
        // including the status update that was meant to be durable. Detect
        // expiry, commit it on its own, then throw once the transition is
        // safely persisted (BUG-008).
        $expired = false;

        $adjustment = DB::transaction(function () use ($data, &$expired): WalletAdjustmentRequest {
            $adjustment = $this->adjustments->findByPublicId($data->tenantId, $data->adjustmentPublicId, lock: true);
            if ($adjustment === null) {
                throw new WalletNotFoundException;
            }

            if ($adjustment->status === WalletAdjustmentStatus::POSTED) {
                return $adjustment; // idempotent replay
            }
            if ($adjustment->status !== WalletAdjustmentStatus::PENDING) {
                throw WalletStateConflictException::forCode('wallet-adjustment-terminal', 'wallet::app.wallet-adjustment-terminal');
            }

            $this->assertNotSelfApproval($adjustment, $data);

            if ($adjustment->expires_at !== null && $adjustment->expires_at->isPast()) {
                $adjustment->update(['status' => WalletAdjustmentStatus::EXPIRED->value]);
                $expired = true;

                return $adjustment;
            }

            $account = $this->accounts->lockById($data->tenantId, (int) $adjustment->wallet_account_id);
            if ($account === null) {
                throw new WalletNotFoundException;
            }
            if ((int) $account->currency_id !== (int) $adjustment->currency_id) {
                throw WalletInvalidAmountException::forCurrency();
            }
            if ($adjustment->direction->isCredit()
                ? ! $account->status->allowsCredits()
                : $account->status->blocksNewOutgoing()) {
                throw WalletStateConflictException::forCode('wallet-state-conflict', 'wallet::app.wallet-state-conflict');
            }

            // Re-validate available balance immediately before posting a debit.
            $amount = (string) $adjustment->amount;
            if ($adjustment->direction->isCredit() === false) {
                $available = bcsub((string) $account->balance, (string) $account->held_balance, 2);
                if (Money::lt($available, $amount)) {
                    throw WalletStateConflictException::forCode('wallet-insufficient-available-balance', 'wallet::app.wallet-insufficient-available-balance');
                }
            }

            $entryType = $adjustment->direction->isCredit()
                ? WalletLedgerEntryType::MANUAL_CREDIT
                : WalletLedgerEntryType::MANUAL_DEBIT;

            $sourceEventKey = SourceEventKeyBuilder::adjustmentPost($data->tenantId, (int) $adjustment->id);

            // Post through the sole ledger writer.
            $entry = $adjustment->direction->isCredit()
                ? $this->ledger->credit(new CreditWalletData(
                    tenantId: $data->tenantId,
                    walletAccountId: (int) $account->id,
                    currencyId: (int) $adjustment->currency_id,
                    amount: $amount,
                    entryType: $entryType,
                    idempotencyKey: $sourceEventKey,
                    sourceEventKey: $sourceEventKey,
                    payloadHash: $adjustment->payload_hash,
                    actorType: $data->decidedByType,
                    actorId: $data->decidedById,
                    reasonCode: $adjustment->reason_code,
                    description: 'Manual adjustment',
                    sourceType: 'wallet_adjustment_request',
                    sourceId: (int) $adjustment->id,
                ))
                : $this->ledger->debit(new DebitWalletData(
                    tenantId: $data->tenantId,
                    walletAccountId: (int) $account->id,
                    currencyId: (int) $adjustment->currency_id,
                    amount: $amount,
                    entryType: $entryType,
                    idempotencyKey: $sourceEventKey,
                    sourceEventKey: $sourceEventKey,
                    payloadHash: $adjustment->payload_hash,
                    actorType: $data->decidedByType,
                    actorId: $data->decidedById,
                    reasonCode: $adjustment->reason_code,
                    description: 'Manual adjustment',
                    sourceType: 'wallet_adjustment_request',
                    sourceId: (int) $adjustment->id,
                ));

            $adjustment->update([
                'status' => WalletAdjustmentStatus::POSTED->value,
                'decided_by_type' => $data->decidedByType,
                'decided_by_id' => $data->decidedById,
                'decision_note' => $data->decisionNote,
                'ledger_entry_id' => $entry->id,
                'decided_at' => now(),
                'posted_at' => now(),
            ]);

            $this->audit->record(
                tenantId: $data->tenantId,
                action: 'wallet.adjustment.approve',
                outcome: WalletAuditOutcome::SUCCEEDED,
                walletAccountId: (int) $account->id,
                actorType: $data->decidedByType,
                actorId: $data->decidedById,
                sourceEventKey: $sourceEventKey,
                amount: $amount,
            );

            DB::afterCommit(fn () => event(new WalletAdjustmentPosted($data->tenantId, (string) $adjustment->public_id, $sourceEventKey, now(), [])));

            return $adjustment;
        }, 3);

        if ($expired) {
            throw WalletStateConflictException::forCode('wallet-adjustment-expired', 'wallet::app.wallet-adjustment-terminal');
        }

        return $adjustment;
    }

    public function reject(DecideWalletAdjustmentData $data): WalletAdjustmentRequest
    {
        return DB::transaction(function () use ($data): WalletAdjustmentRequest {
            $adjustment = $this->adjustments->findByPublicId($data->tenantId, $data->adjustmentPublicId, lock: true);
            if ($adjustment === null) {
                throw new WalletNotFoundException;
            }
            if ($adjustment->status === WalletAdjustmentStatus::REJECTED) {
                return $adjustment;
            }
            if ($adjustment->status !== WalletAdjustmentStatus::PENDING) {
                throw WalletStateConflictException::forCode('wallet-adjustment-terminal', 'wallet::app.wallet-adjustment-terminal');
            }

            $this->assertNotSelfApproval($adjustment, $data);

            $adjustment->update([
                'status' => WalletAdjustmentStatus::REJECTED->value,
                'decided_by_type' => $data->decidedByType,
                'decided_by_id' => $data->decidedById,
                'decision_note' => $data->decisionNote,
                'decided_at' => now(),
            ]);

            $this->audit->record(
                tenantId: $data->tenantId,
                action: 'wallet.adjustment.reject',
                outcome: WalletAuditOutcome::SUCCEEDED,
                walletAccountId: (int) $adjustment->wallet_account_id,
                actorType: $data->decidedByType,
                actorId: $data->decidedById,
            );

            return $adjustment;
        }, 3);
    }

    public function list(int $tenantId, array $filters = []): array
    {
        $perPage = (int) ($filters['per_page'] ?? 15);
        $paginator = $this->adjustments->adjustmentQueryForTenant($tenantId)
            ->filter(array_filter([
                'search' => $filters['search'] ?? null,
                'status' => $filters['status'] ?? null,
                'direction' => $filters['direction'] ?? null,
            ], static fn ($value) => $value !== null && $value !== ''))
            ->with(['walletAccount.user'])
            ->paginate($perPage);

        return [
            'items' => $paginator->getCollection()->all(),
            'pagination' => ['current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'total' => $paginator->total()],
        ];
    }

    private function assertNotSelfApproval(WalletAdjustmentRequest $adjustment, DecideWalletAdjustmentData $data): void
    {
        if ($data->decidedById !== null
            && (int) $adjustment->requested_by_id === $data->decidedById
            && $adjustment->requested_by_type === $data->decidedByType) {
            throw new WalletSelfApprovalForbiddenException;
        }
    }
}
