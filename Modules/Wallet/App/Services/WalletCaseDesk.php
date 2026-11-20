<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Wallet\App\Contracts\WalletAdjustmentServiceInterface;
use Modules\Wallet\App\DTOs\Adjustment\CreateWalletAdjustmentData;
use Modules\Wallet\App\Enums\WalletAdjustmentDirection;
use Modules\Wallet\App\Enums\WalletAuditOutcome;
use Modules\Wallet\App\Enums\WalletReconciliationCaseType as Finding;
use Modules\Wallet\App\Enums\WalletReconciliationStatus as Status;
use Modules\Wallet\App\Exceptions\WalletNotFoundException;
use Modules\Wallet\App\Exceptions\WalletStateConflictException;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Models\WalletReconciliationCase;
use Modules\Wallet\App\Repositories\WalletAccountRepository;
use Modules\Wallet\App\Repositories\WalletEvidenceRepository;
use Modules\Wallet\App\Repositories\WalletReconciliationCaseRepository;
use Modules\Wallet\App\Repositories\WalletSourceOwnershipRepository;
use Modules\Wallet\App\Support\Money;

final class WalletCaseDesk
{
    public function __construct(
        private WalletReconciliationService $checks,
        private WalletAccountRepository $accounts,
        private WalletReconciliationCaseRepository $cases,
        private WalletAdjustmentServiceInterface $adjustments,
        private WalletAuditService $audit,
        private WalletEvidenceRepository $evidence,
        private WalletSourceOwnershipRepository $ownership,
    ) {}

    public function detail(int $tenant, string $id): array
    {
        $case = $this->cases->findByPublicId($tenant, $id) ?? throw new WalletNotFoundException;
        $events = DB::table('wallet_reconciliation_case_events')->where('tenant_id', $tenant)->where('case_id', $case->id)
            ->orderBy('id')->get(['action', 'actor_id', 'evidence', 'created_at'])->map(function ($event) use ($tenant) {
                $event->evidence = json_decode($event->evidence, true, flags: JSON_THROW_ON_ERROR);
                if ($event->action === 'compensation-request' && isset($event->evidence['adjustment_public_id'])) {
                    $event->adjustment = DB::table('wallet_adjustment_requests as a')->leftJoin('wallet_ledger_entries as l', function ($join) {
                        $join->on('l.id', '=', 'a.ledger_entry_id')->on('l.tenant_id', '=', 'a.tenant_id');
                    })->where('a.tenant_id', $tenant)->where('a.public_id', $event->evidence['adjustment_public_id'])
                        ->first(['a.public_id', 'a.status', 'l.public_id as ledger_public_id']);
                }

                return $event;
            });
        $account = $case->walletAccount()->where('tenant_id', $tenant)->first();

        return ['case' => [...$case->toArray(), 'events' => $events, 'account_public_id' => $account?->public_id, 'compensation' => $this->compensation($case, $account)]];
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
            DB::table('tenants')->where('id', $tenant)->lockForUpdate()->firstOrFail();
            $accountId = $reference->wallet_account_id;
            if (! $accountId && isset($reference->evidence['source_table'], $reference->evidence['source_id'])) {
                $accountId = $this->ownership->repairedAccount($reference->evidence['source_table'], $tenant, (int) $reference->evidence['source_id']);
            }
            if (! $accountId && isset($reference->evidence['order_id'])) {
                $accountId = DB::table('orders as o')->join('wallet_accounts as a', function ($join) {
                    $join->on('a.user_id', '=', 'o.user_id')->on('a.currency_id', '=', 'o.currency_id')->on('a.tenant_id', '=', 'o.tenant_id');
                })->where('o.tenant_id', $tenant)->where('o.id', $reference->evidence['order_id'])->value('a.id');
            }
            $account = $accountId ? $this->accounts->lockById($tenant, (int) $accountId) : null;
            $case = $this->cases->findByPublicId($tenant, $id, lock: true) ?? throw new WalletNotFoundException;
            $key = $input['request_key'];
            ksort($input);
            $hash = hash('sha256', json_encode([$id, $action, $actorType, $actorId, $input], JSON_THROW_ON_ERROR));
            $event = DB::table('wallet_reconciliation_case_events')->where('tenant_id', $tenant)->where('request_key', $key)->first();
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
                if (! DB::table('tenant_admins')->where('tenant_id', $tenant)->where('id', $assignee)->exists()) {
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
                $prior = DB::table('wallet_reconciliation_case_events')->where('tenant_id', $tenant)->where('case_id', $case->id)
                    ->where('action', $action)->get(['evidence']);
                foreach ($prior as $old) {
                    $adjustmentId = json_decode($old->evidence, true)['adjustment_public_id'];
                    if (DB::table('wallet_adjustment_requests')->where('tenant_id', $tenant)->where('public_id', $adjustmentId)->whereIn('status', [1, 2, 3])->exists()) {
                        $this->conflict('wallet-case-compensation-pending');
                    }
                }
                $adjustment = $this->adjustments->request(new CreateWalletAdjustmentData(
                    $tenant, (int) $account->id, (int) $account->currency_id, WalletAdjustmentDirection::from((int) $input['direction']),
                    Money::normalize($input['amount']), $input['reason_code'], $input['note'], 'case:'.$key, $hash,
                    requestedByType: $actorType, requestedById: $actorId,
                ));
                $facts['adjustment_public_id'] = $adjustment->public_id;
            } else {
                $active = $account ? $this->checks->checkAccount($tenant, (int) $account->id) : [];
                $case->refresh();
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
                    $pending = DB::table('wallet_reconciliation_case_events')->where('tenant_id', $tenant)->where('case_id', $case->id)
                        ->where('action', 'compensation-request')->get(['request_key'])->pluck('request_key')->map(fn ($key) => 'case:'.$key);
                    if (DB::table('wallet_adjustment_requests')->where('tenant_id', $tenant)->whereIn('idempotency_key', $pending)
                        ->whereIn('status', [1, 2])->exists()) {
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
                $request = DB::table('wallet_reconciliation_case_events')->where('tenant_id', $tenant)->where('case_id', $case->id)
                    ->where('action', 'compensation-request')->latest('id')->value('evidence');
                if ($request) {
                    $receipt = DB::table('wallet_adjustment_requests')->where('tenant_id', $tenant)->where('wallet_account_id', $accountId)
                        ->where('public_id', json_decode($request, true)['adjustment_public_id'])->where('status', 3)->value('ledger_entry_id');
                    $changes['compensating_ledger_entry_id'] = $receipt;
                }
            }
            $case->update([...$changes, 'revision' => $case->revision + 1]);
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
            return DB::table('wallet_cashback_grants')->where('tenant_id', $case->tenant_id)->where('id', $grant)
                ->where('user_id', $account->user_id)->where('currency_id', $account->currency_id)
                ->where('order_id', $order)->where('status', 2)->whereColumn('expected_amount', 'posted_amount')->exists();
        }
        if ($refund = $case->evidence['refund_id'] ?? null) {
            return $this->evidence->hasRefundReceipt($account, (int) $order, (int) $refund);
        }

        $tender = DB::table('order_wallet_payments')->where('tenant_id', $case->tenant_id)->where('wallet_account_id', $account->id)
            ->where('order_id', $order);
        if ((clone $tender)->where('status', 2)->whereNotNull('capture_ledger_entry_id')->exists()) {
            return true;
        }

        return (clone $tender)->where('status', 3)->whereNull('capture_ledger_entry_id')->exists()
            && DB::table('orders')->where('tenant_id', $case->tenant_id)->where('id', $order)
                ->where('status', OrderStatusCode::CANCELLED->value)
                ->whereNotIn('payment_status', [4, 6, 7])->exists();
    }

    private function conflict(string $code): never
    {
        throw WalletStateConflictException::forCode($code, 'wallet::app.'.$code);
    }
}
