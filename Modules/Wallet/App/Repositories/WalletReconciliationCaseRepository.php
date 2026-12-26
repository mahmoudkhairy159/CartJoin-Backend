<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\App\Contracts\WalletReconciliationCaseRepositoryInterface;
use Modules\Wallet\App\Enums\WalletAdjustmentStatus;
use Modules\Wallet\App\Enums\WalletReconciliationStatus;
use Modules\Wallet\App\Models\WalletReconciliationCase;
use Modules\Wallet\App\Repositories\Concerns\TenantScopedRepository;

/**
 * WalletReconciliationCase repository (T032).
 */
final class WalletReconciliationCaseRepository extends TenantScopedRepository implements WalletReconciliationCaseRepositoryInterface
{
    public function model(): string
    {
        return WalletReconciliationCase::class;
    }

    public function findByPublicId(int $tenantId, string $publicId, bool $lock = false): ?WalletReconciliationCase
    {
        $query = $this->queryForTenant($tenantId)->where('public_id', $publicId);

        /** @var WalletReconciliationCase|null $result */
        $result = ($lock ? $query->lockForUpdate() : $query)->first();

        return $result;
    }

    public function findByDeduplicationKey(int $tenantId, string $key, bool $lock = false): ?WalletReconciliationCase
    {
        $query = $this->queryForTenant($tenantId)->where('deduplication_key', $key);
        /** @var WalletReconciliationCase|null $result */
        $result = ($lock ? $query->lockForUpdate() : $query)->first();

        return $result;
    }

    public function platformTenant(string $publicId): ?int
    {
        $tenantId = DB::table('wallet_reconciliation_cases')->where('public_id', $publicId)->value('tenant_id');

        return $tenantId === null ? null : (int) $tenantId;
    }

    /** Only the permission-gated platform list can omit the tenant. */
    public function page(?int $tenantId, array $filters, int $page, int $perPage): LengthAwarePaginator
    {
        $cases = $tenantId === null ? WalletReconciliationCase::query() : $this->queryForTenant($tenantId);

        return $cases->latest()->orderByDesc('id')
            ->addSelect(['wallet_reconciliation_cases.*', 'account_public_id' => DB::table('wallet_accounts')->select('public_id')
                ->whereColumn('wallet_accounts.id', 'wallet_reconciliation_cases.wallet_account_id')
                ->whereColumn('wallet_accounts.tenant_id', 'wallet_reconciliation_cases.tenant_id')->limit(1)])
            ->filter(array_filter([
                'search' => $filters['search'] ?? null,
                'status' => $filters['status'] ?? null,
                'severity' => $filters['severity'] ?? null,
                'caseType' => $filters['case_type'] ?? null,
            ], static fn ($value) => $value !== null && $value !== ''))
            ->paginate($perPage, ['*'], 'page', $page);
    }

    public function timeline(int $tenantId, int $caseId): Collection
    {
        $events = DB::table('wallet_reconciliation_case_events')
            ->where('tenant_id', $tenantId)->where('case_id', $caseId)
            ->orderBy('id')->get(['action', 'actor_id', 'evidence', 'created_at']);
        $references = [];
        foreach ($events as $index => $event) {
            $event->evidence = json_decode($event->evidence, true, flags: JSON_THROW_ON_ERROR);
            if ($event->action === 'compensation-request' && isset($event->evidence['adjustment_public_id'])) {
                $references[$index] = $event->evidence['adjustment_public_id'];
            }
        }
        if ($references === []) {
            return $events;
        }

        $adjustments = DB::table('wallet_adjustment_requests as a')
            ->leftJoin('wallet_ledger_entries as l', function ($join) {
                $join->on('l.id', '=', 'a.ledger_entry_id')->on('l.tenant_id', '=', 'a.tenant_id');
            })
            ->where('a.tenant_id', $tenantId)
            ->whereIn('a.public_id', array_unique($references))
            ->get(['a.public_id', 'a.status', 'l.public_id as ledger_public_id'])
            ->keyBy('public_id');

        foreach ($references as $index => $publicId) {
            $event = $events->get($index);
            $event->adjustment = $adjustments->get($publicId);
            if ($event->adjustment === null) {
                unset($event->evidence['adjustment_public_id']);
            }
        }

        return $events;
    }

    public function hasBlockingCompensation(int $tenantId, int $caseId): bool
    {
        $references = DB::table('wallet_reconciliation_case_events')
            ->where('tenant_id', $tenantId)->where('case_id', $caseId)
            ->where('action', 'compensation-request')->pluck('evidence')
            ->map(static fn (string $value) => json_decode($value, true, flags: JSON_THROW_ON_ERROR)['adjustment_public_id'] ?? null)
            ->filter()->unique()->values();

        return $references->isNotEmpty() && DB::table('wallet_adjustment_requests')
            ->where('tenant_id', $tenantId)->whereIn('public_id', $references)
            ->whereIn('status', [
                WalletAdjustmentStatus::PENDING->value,
                WalletAdjustmentStatus::APPROVED->value,
                WalletAdjustmentStatus::POSTED->value,
            ])->exists();
    }

    public function countBlockingForAccount(int $tenantId, int $accountId): int
    {
        return (int) $this->queryForTenant($tenantId)
            ->where('wallet_account_id', $accountId)
            ->whereIn('status', [WalletReconciliationStatus::OPEN->value, WalletReconciliationStatus::INVESTIGATING->value])
            ->count();
    }

    public function openCase(int $tenantId, array $attributes): WalletReconciliationCase
    {
        $record = new WalletReconciliationCase(['tenant_id' => $tenantId] + $attributes);
        if (! $record->save()) {
            throw new \RuntimeException('Wallet reconciliation case was not recorded.');
        }

        return $record;
    }

    public function updateCase(WalletReconciliationCase $record, array $changes): void
    {
        $this->updateOwned($record, $changes);
    }

    public function lockTenant(int $tenantId): void
    {
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
    }

    public function recordEvent(WalletReconciliationCase $case, string $action, array $facts, ?int $actor, ?string $key, ?string $hash): void
    {
        DB::table('wallet_reconciliation_case_events')->insert([
            'tenant_id' => $case->tenant_id, 'case_id' => $case->id, 'action' => $action,
            'actor_id' => $actor, 'request_key' => $key, 'payload_hash' => $hash,
            'evidence' => json_encode($facts, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }

    public function eventByKey(int $tenantId, string $key): ?object
    {
        return DB::table('wallet_reconciliation_case_events')->where('tenant_id', $tenantId)->where('request_key', $key)->first();
    }

    public function ownsAssignee(int $tenantId, int $assignee): bool
    {
        return DB::table('tenant_admins')->where('tenant_id', $tenantId)->where('id', $assignee)->exists();
    }

    public function hasPendingCompensation(int $tenantId, int $caseId): bool
    {
        $pending = DB::table('wallet_reconciliation_case_events')->where('tenant_id', $tenantId)->where('case_id', $caseId)
            ->where('action', 'compensation-request')->pluck('request_key')->map(fn ($key) => 'case:'.$key);

        return DB::table('wallet_adjustment_requests')->where('tenant_id', $tenantId)->whereIn('idempotency_key', $pending)
            ->whereIn('status', [WalletAdjustmentStatus::PENDING->value, WalletAdjustmentStatus::APPROVED->value])->exists();
    }

    public function compensationLedgerEntry(int $tenantId, int $caseId, int $accountId): ?int
    {
        $request = DB::table('wallet_reconciliation_case_events')->where('tenant_id', $tenantId)->where('case_id', $caseId)
            ->where('action', 'compensation-request')->latest('id')->value('evidence');
        if (! $request) {
            return null;
        }

        $publicId = json_decode($request, true, flags: JSON_THROW_ON_ERROR)['adjustment_public_id'] ?? null;
        $receipt = DB::table('wallet_adjustment_requests')->where('tenant_id', $tenantId)->where('wallet_account_id', $accountId)
            ->where('public_id', $publicId)->where('status', WalletAdjustmentStatus::POSTED->value)->value('ledger_entry_id');

        return $receipt === null ? null : (int) $receipt;
    }
}
