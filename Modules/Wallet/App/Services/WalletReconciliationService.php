<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Wallet\App\Enums\WalletReconciliationCaseType;
use Modules\Wallet\App\Enums\WalletReconciliationSeverity;
use Modules\Wallet\App\Enums\WalletReconciliationStatus;
use Modules\Wallet\App\Exceptions\WalletNotFoundException;
use Modules\Wallet\App\Models\WalletReconciliationCase;
use Modules\Wallet\App\Repositories\WalletAccountRepository;
use Modules\Wallet\App\Repositories\WalletEvidenceRepository;
use Modules\Wallet\App\Repositories\WalletReconciliationCaseRepository;
use Modules\Wallet\App\Support\Money;

/**
 * Reconciliation service (T123 / US6).
 *
 * Detects drift between account projections and ledger/hold authorities,
 * upserts idempotent cases, and NEVER auto-corrects financial history.
 */
final class WalletReconciliationService
{
    public function __construct(
        private readonly WalletReconciliationCaseRepository $cases,
        private readonly WalletAccountRepository $accounts,
        private readonly WalletEvidenceRepository $evidence,
    ) {}

    /**
     * Reconcile a single tenant's accounts in bounded chunks.
     */
    public function reconcileTenant(int $tenantId): array
    {
        $batch = (int) config('wallet.reconciliation_batch_size', 500);
        $mismatches = 0;

        $this->accounts->accountQueryForTenant($tenantId)
            ->select('id')
            ->chunkById($batch, function ($accountIds) use ($tenantId, &$mismatches): void {
                foreach ($accountIds as $row) {
                    $mismatches += $this->reconcileAccount($tenantId, (int) $row->id) ? 1 : 0;
                }
            });

        return ['tenant_id' => $tenantId, 'mismatches' => $mismatches];
    }

    /**
     * Compare one account's posted/held projections to its authorities.
     */
    public function reconcileAccount(int $tenantId, int $accountId): bool
    {
        return $this->checkAccount($tenantId, $accountId) !== [];
    }

    /** Return the exact active finding keys for evidence-gated resolution. */
    public function checkAccount(int $tenantId, int $accountId): array
    {
        return DB::transaction(function () use ($tenantId, $accountId): array {
            $account = $this->accounts->lockById($tenantId, $accountId);
            if ($account === null) {
                throw new WalletNotFoundException;
            }
            $active = [];
            foreach ($this->evidence->discrepancies($account) as [$type, $suffix, $expected, $actual, $facts]) {
                $case = $this->upsertCase($tenantId, $accountId, $type, $expected === null ? null : (string) $expected,
                    $actual === null ? null : (string) $actual, $facts, $suffix,
                    $type === WalletReconciliationCaseType::RETAINED_HOLD ? WalletReconciliationSeverity::MEDIUM : WalletReconciliationSeverity::HIGH);
                $active[] = $case->deduplication_key;
            }

            return $active;
        }, 3);
    }

    public function recordMissingOwner(int $tenant, string $table, int $id): string
    {
        return $this->upsertCase($tenant, null, WalletReconciliationCaseType::TENANT_CURRENCY_MISMATCH, null, null,
            ['source_table' => $table, 'source_id' => $id, 'reason' => 'missing_scoped_owner'], 'source:'.$table.':'.$id,
            WalletReconciliationSeverity::CRITICAL)->deduplication_key;
    }

    /** Includes source transactions whose buyer has no account to visit during the account scan. */
    public function checkUnownedSources(int $tenant, int $cursor, int $limit): array
    {
        $orders = DB::table('orders')->where('orders.tenant_id', $tenant)
            ->where(function ($q) use ($tenant) {
                $q->where('orders.wallet_total', '>', 0)->orWhereExists(function ($r) use ($tenant) {
                    $r->selectRaw('1')->from('refunds')->whereColumn('refunds.order_id', 'orders.id')
                        ->where('refunds.tenant_id', $tenant)->where('refunds.status', 3)
                        ->where(fn ($f) => $f->where('refunds.destination', 2)->orWhere('refunds.funding_rail', 2));
                });
            })->whereNotExists(function ($q) use ($tenant) {
                $q->selectRaw('1')->from('wallet_accounts')->where('tenant_id', $tenant)
                    ->whereColumn('user_id', 'orders.user_id')->whereColumn('currency_id', 'orders.currency_id');
            });
        $found = [];
        foreach ($orders->where('orders.id', '>', $cursor)->where('orders.id', '<=', $limit)->select('orders.id')->orderBy('orders.id')->limit(50)->get() as $order) {
            $case = $this->upsertCase($tenant, null, WalletReconciliationCaseType::SOURCE_MISMATCH, null, null,
                ['order_id' => $order->id, 'reason' => 'missing_wallet_account'], 'order:'.$order->id, WalletReconciliationSeverity::HIGH);
            $found[(int) $order->id] = $case->deduplication_key;
        }

        return $found;
    }

    /**
     * Open a recovery case for an integration failure (used by refund service).
     */
    public function openRecoveryCase(int $tenantId, int $accountId, string $deduplicationKey, array $evidence): string
    {
        if (($evidence['error_code'] ?? null) === 'wallet-retained-after-handoff') {
            $hold = DB::table('wallet_holds')->where('tenant_id', $tenantId)->where('wallet_account_id', $accountId)
                ->where('public_id', $evidence['hold_public_id'])->firstOrFail();

            return (string) $this->upsertCase($tenantId, $accountId, WalletReconciliationCaseType::RETAINED_HOLD, '0.00',
                (string) $hold->amount, ['hold_id' => $hold->id, 'order_id' => $hold->order_id, 'physical_handoff' => true],
                'hold:'.$hold->id, WalletReconciliationSeverity::MEDIUM)->public_id;
        }
        $case = $this->upsertCase(
            tenantId: $tenantId,
            accountId: $accountId,
            type: WalletReconciliationCaseType::INTEGRATION_FAILURE,
            expected: null,
            actual: null,
            evidence: $evidence,
            deduplicationSuffix: $deduplicationKey,
            severity: WalletReconciliationSeverity::HIGH,
        );

        return (string) $case->public_id;
    }

    /**
     * Upsert an idempotent case. Repeated detection refreshes last_detected_at
     * and merges evidence; it NEVER corrects the underlying financial rows.
     */
    private function upsertCase(
        int $tenantId,
        ?int $accountId,
        WalletReconciliationCaseType $type,
        ?string $expected,
        ?string $actual,
        array $evidence,
        string $deduplicationSuffix = '',
        ?WalletReconciliationSeverity $severity = null,
    ): WalletReconciliationCase {
        $deduplicationKey = "wallet:{$type->value}:{$tenantId}:{$accountId}".($deduplicationSuffix !== '' ? ":{$deduplicationSuffix}" : '');

        $difference = $expected !== null && $actual !== null ? bcsub($expected, $actual, 2) : null;
        $amounts = ['expected' => $expected, 'actual' => $actual, 'difference' => $difference];
        foreach ($amounts as $name => $number) {
            if ($number !== null && ! Money::isValidAmount(ltrim($number, '-'))) {
                $evidence[$name.'_outside_decimal_range'] = $number;
                $amounts[$name] = null;
            }
        }
        ['expected' => $expected, 'actual' => $actual, 'difference' => $difference] = $amounts;

        return DB::transaction(function () use ($difference, $tenantId, $accountId, $type, $severity, $deduplicationKey, $expected, $actual, $evidence): WalletReconciliationCase {
            // Serialize the first detection as well as updates to an existing case.
            if ($accountId === null) {
                DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
            } else {
                $this->accounts->lockById($tenantId, $accountId) ?? throw new WalletNotFoundException;
            }
            $existing = $this->cases->findByDeduplicationKey($tenantId, $deduplicationKey, lock: true);
            $hash = hash('sha256', json_encode([$expected, $actual, $evidence], JSON_THROW_ON_ERROR));
            if ($existing !== null) {
                if ($existing->evidence_hash !== $hash || $existing->status === WalletReconciliationStatus::RESOLVED) {
                    $existing->update([
                        'status' => $existing->status === WalletReconciliationStatus::INVESTIGATING
                            ? WalletReconciliationStatus::INVESTIGATING : WalletReconciliationStatus::OPEN,
                        'revision' => $existing->revision + 1,
                        'expected_amount' => $expected, 'actual_amount' => $actual,
                        'difference_amount' => $difference,
                        'evidence' => $evidence, 'evidence_hash' => $hash, 'resolved_at' => null,
                    ]);
                    $this->recordEvent($existing, 'detected', $evidence);
                }
                $existing->update(['last_detected_at' => now()]);

                return $existing;
            }

            $case = WalletReconciliationCase::query()->create([
                'public_id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'wallet_account_id' => $accountId,
                'case_type' => $type->value,
                'severity' => ($severity ?? WalletReconciliationSeverity::MEDIUM)->value,
                'status' => WalletReconciliationStatus::OPEN->value,
                'deduplication_key' => $deduplicationKey,
                'expected_amount' => $expected,
                'actual_amount' => $actual,
                'difference_amount' => $difference,
                'evidence' => $evidence,
                'evidence_hash' => $hash,
                'detected_at' => now(),
                'last_detected_at' => now(),
            ]);
            $this->recordEvent($case, 'detected', $evidence);

            return $case;
        }, 3);
    }

    public function recordEvent(WalletReconciliationCase $case, string $action, array $facts, ?int $actor = null, ?string $key = null, ?string $hash = null): void
    {
        DB::table('wallet_reconciliation_case_events')->insert([
            'tenant_id' => $case->tenant_id, 'case_id' => $case->id, 'action' => $action,
            'actor_id' => $actor, 'request_key' => $key, 'payload_hash' => $hash,
            'evidence' => json_encode($facts, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }
}
