<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\Wallet\App\Contracts\WalletAccountRepositoryInterface;
use Modules\Wallet\App\Contracts\WalletAdjustmentServiceInterface;
use Modules\Wallet\App\Contracts\WalletAuditServiceInterface;
use Modules\Wallet\App\Contracts\WalletEvidenceRepositoryInterface;
use Modules\Wallet\App\Contracts\WalletReconciliationCaseRepositoryInterface;
use Modules\Wallet\App\Contracts\WalletReconciliationServiceInterface;
use Modules\Wallet\App\Contracts\WalletSourceOwnershipRepositoryInterface;
use Modules\Wallet\App\DTOs\Adjustment\CreateWalletAdjustmentData;
use Modules\Wallet\App\Enums\WalletAdjustmentDirection;
use Modules\Wallet\App\Enums\WalletAuditOutcome;
use Modules\Wallet\App\Enums\WalletReconciliationCaseType as Finding;
use Modules\Wallet\App\Enums\WalletReconciliationStatus as Status;
use Modules\Wallet\App\Exceptions\WalletNotFoundException;
use Modules\Wallet\App\Exceptions\WalletStateConflictException;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Models\WalletReconciliationCase;
use Modules\Wallet\App\Support\Money;

final class WalletCaseDesk
{
    public function __construct(
        private WalletReconciliationServiceInterface $checks,
        private WalletAccountRepositoryInterface $accounts,
        private WalletReconciliationCaseRepositoryInterface $cases,
        private WalletAdjustmentServiceInterface $adjustments,
        private WalletAuditServiceInterface $audit,
        private WalletEvidenceRepositoryInterface $evidence,
        private WalletSourceOwnershipRepositoryInterface $ownership,
    ) {}

    public function detail(int $tenant, string $id): array
    {
        $case = $this->cases->findByPublicId($tenant, $id) ?? throw new WalletNotFoundException;
        $events = $this->cases->timeline($tenant, (int) $case->id);
        $account = $case->wallet_account_id === null ? null : $this->accounts->accountById($tenant, (int) $case->wallet_account_id);

        return ['case' => [...$this->projection($case, $account?->public_id), 'events' => $events, 'compensation' => $this->compensation($case, $account)]];
    }

    public function projection(WalletReconciliationCase $case, ?string $accountPublicId): array
    {
        // Preserve the case when a broken historical reference cannot be resolved in its store.
        return [
            ...$case->toArray(),
            'wallet_account_id' => $accountPublicId === null ? null : $case->wallet_account_id,
            'account_public_id' => $accountPublicId,
        ];
    }

    private function compensation(WalletReconciliationCase $case, ?WalletAccount $account): ?array
    {
        if ($case->status->isTerminal() || ! $account || $case->case_type !== Finding::SOURCE_MISMATCH || ! isset($case->evidence['adjustment_id'])) {
            return null;
        }
        $delta = $this->evidence->manualDifference($account, (int) $case->evidence['adjustment_id']);
        if ($delta === null || ! Money::isValidPositiveAmount(ltrim($delta, '-'))) {
            return null;
        }

        return ['amount' => ltrim($delta, '-'), 'direction' => Money::gt($delta, '0.00') ? 1 : 2];
    }

    public function command(int $tenant, string $id, string $action, array $input, string $actorType, int $actorId): array
    {
        $reference = $this->cases->findByPublicId($tenant, $id) ?? throw new WalletNotFoundException;

        return DB::transaction(function () use ($reference, $tenant, $id, $action, $input, $actorType, $actorId) {
            $this->cases->lockTenant($tenant);
            $accountId = $reference->wallet_account_id;
            if (! $accountId && isset($reference->evidence['source_table'], $reference->evidence['source_id'])) {
                $accountId = $this->ownership->repairedAccount($reference->evidence['source_table'], $tenant, (int) $reference->evidence['source_id']);
            }
            if (! $accountId && isset($reference->evidence['order_id'])) {
                $accountId = $this->evidence->orderAccountId($tenant, (int) $reference->evidence['order_id']);
            }
            $account = $accountId ? $this->accounts->lockById($tenant, (int) $accountId) : null;
            $case = $this->cases->findByPublicId($tenant, $id, lock: true) ?? throw new WalletNotFoundException;
            $key = $input['request_key'];
            ksort($input);
            $hash = hash('sha256', json_encode([$id, $action, $actorType, $actorId, $input], JSON_THROW_ON_ERROR));
            $event = $this->cases->eventByKey($tenant, $key);
            if ($event) {
                if (! hash_equals($event->payload_hash, $hash)) {
                    $this->conflict('wallet-idempotency-conflict');
                }

                return $this->detail($tenant, $id);
            }
            if ($case->status->isTerminal() || (isset($input['revision']) && (int) $input['revision'] !== (int) $case->revision)) {
                $this->conflict('wallet-case-revision-conflict');
            }
            $facts = ['note' => $input['note'] ?? null];
            $changes = ['status' => Status::INVESTIGATING];
            if ($action === 'assign') {
                $assignee = (int) ($input['assigned_to'] ?? $actorId);
                if (! $this->cases->ownsAssignee($tenant, $assignee)) {
                    throw new WalletNotFoundException;
                }
                $changes += ['assigned_to_type' => $actorType, 'assigned_to_id' => $assignee];
                $facts['assigned_to'] = $assignee;
            } elseif ($action === 'compensation-request') {
                $correction = $this->compensation($case, $account);
                if (! $correction || ! Money::isValidPositiveAmount($input['amount']) || Money::ne($input['amount'], $correction['amount'])
                    || (int) $input['direction'] !== $correction['direction']) {
                    $this->conflict('wallet-case-compensation-invalid');
                }
                if ($this->cases->hasBlockingCompensation($tenant, (int) $case->id)) {
                    $this->conflict('wallet-case-compensation-pending');
                }
                $adjustment = $this->adjustments->request(new CreateWalletAdjustmentData(
                    $tenant, (int) $account->id, (int) $account->currency_id, WalletAdjustmentDirection::from((int) $input['direction']),
                    Money::normalize($input['amount']), $input['reason_code'], $input['note'], 'case:'.$key, $hash,
                    requestedByType: $actorType, requestedById: $actorId,
                ));
                $facts['adjustment_public_id'] = $adjustment->public_id;
            } else {
                $active = $account ? $this->checks->checkAccount($tenant, (int) $account->id) : [];
                $case = $this->cases->findByPublicId($tenant, $id, lock: true) ?? throw new WalletNotFoundException;
                $clear = $account !== null && ! in_array($case->deduplication_key, $active, true);
                if ($case->evidence_hash === null || in_array($case->case_type,
                    [Finding::TENANT_CURRENCY_MISMATCH, Finding::IDEMPOTENCY_CONFLICT, Finding::NEGATIVE_RECOVERY], true)) {
                    $clear = $clear && $active === [];
                }
                if (! $case->wallet_account_id || $case->case_type === Finding::INTEGRATION_FAILURE) {
                    $clear = $clear && $active === [] && $this->sourceRecovered($case, $account);
                }
                $facts += ['clear' => $clear, 'active_findings' => $active, 'evidence_hash' => $case->evidence_hash];
                if ($action !== 'recheck') {
                    if ($this->cases->hasPendingCompensation($tenant, (int) $case->id)) {
                        $this->conflict('wallet-case-compensation-pending');
                    }
                    $retained = $case->case_type === Finding::RETAINED_HOLD && $action === 'dismiss' && in_array($case->deduplication_key, $active, true);
                    if (! $clear && ! $retained) {
                        $this->conflict('wallet-case-source-unresolved');
                    }
                    $changes = ['status' => $action === 'dismiss' ? Status::DISMISSED : Status::RESOLVED,
                        'resolution_note' => $input['note'], 'resolved_at' => now()];
                }
            }
            if (($changes['status'] ?? null) === Status::RESOLVED) {
                $changes['compensating_ledger_entry_id'] = $this->cases->compensationLedgerEntry($tenant, (int) $case->id, (int) $accountId);
            }
            $this->cases->updateCase($case, [...$changes, 'revision' => $case->revision + 1]);
            $this->checks->recordEvent($case, $action, $facts, $actorId, $key, $hash);
            $this->audit->record(tenantId: $tenant, action: 'wallet.reconciliation.'.$action,
                outcome: WalletAuditOutcome::SUCCEEDED, walletAccountId: $accountId ? (int) $accountId : null,
                actorType: $actorType, actorId: $actorId, targetPublicId: $id);

            return $this->detail($tenant, $id);
        }, 3);
    }

    private function sourceRecovered(WalletReconciliationCase $case, WalletAccount $account): bool
    {
        $order = $case->evidence['order_id'] ?? null;
        if (isset($case->evidence['source_table'], $case->evidence['source_id'])) {
            return (int) $account->id === $this->ownership->repairedAccount($case->evidence['source_table'], (int) $case->tenant_id, (int) $case->evidence['source_id']);
        }
        if (! $order) {
            return false;
        }
        if ($case->case_type !== Finding::INTEGRATION_FAILURE) {
            return true;
        }
        if ($grant = $case->evidence['grant_id'] ?? null) {
            return $this->evidence->cashbackRecovered($account, (int) $order, (int) $grant);
        }
        if ($refund = $case->evidence['refund_id'] ?? null) {
            return $this->evidence->hasRefundReceipt($account, (int) $order, (int) $refund);
        }

        return $this->evidence->tenderRecovered($account, (int) $order);
    }

    private function conflict(string $code): never
    {
        throw WalletStateConflictException::forCode($code, 'wallet::app.'.$code);
    }
}
