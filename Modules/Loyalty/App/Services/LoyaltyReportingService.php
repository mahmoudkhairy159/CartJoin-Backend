<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use App\Support\ApiPagination;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Loyalty\App\Contracts\LoyaltyReportingServiceInterface;
use Modules\Loyalty\App\Enums\LoyaltyAccountStatus;
use Modules\Loyalty\App\Enums\LoyaltyExportStatus;
use Modules\Loyalty\App\Enums\LoyaltyLotStatus;
use Modules\Loyalty\App\Enums\LoyaltyRiskAlertStatus;
use Modules\Loyalty\App\Enums\LoyaltyTransactionType;
use Modules\Loyalty\App\Exceptions\LoyaltyIneligibleException;
use Modules\Loyalty\App\Exceptions\LoyaltyStateConflictException;
use Modules\Loyalty\App\Jobs\GenerateLoyaltyExportJob;
use Modules\Loyalty\App\Jobs\ReconcileLoyaltyBalancesJob;
use Modules\Loyalty\App\Models\LoyaltyExport;
use Modules\Loyalty\App\Models\LoyaltyProgram;
use Modules\Loyalty\App\Models\LoyaltyReconciliationRun;
use Modules\Loyalty\App\Models\LoyaltyRiskAlert;
use Modules\Loyalty\App\Repositories\LoyaltyAccountRepository;
use Modules\Loyalty\App\Repositories\LoyaltyLedgerRepository;
use Modules\Loyalty\App\Repositories\LoyaltyOperationsRepository;
use Modules\Tenant\App\Models\Tenant;

/**
 * Liability/aging/engagement reports, zero-difference reconciliation alerts,
 * queued exports with tenant-isolated storage and formula neutralization.
 */
final class LoyaltyReportingService implements LoyaltyReportingServiceInterface
{
    public function __construct(
        private LoyaltyAccountRepository $accounts,
        private LoyaltyLedgerRepository $ledger,
        private LoyaltyOperationsRepository $operations,
        private LoyaltyAuditService $audit,
    ) {}

    public function liability(int $tenantId): array
    {
        $outstanding = (int) $this->ledger->lotQueryForTenant($tenantId)
            ->whereIn('status', [LoyaltyLotStatus::AVAILABLE->value, LoyaltyLotStatus::RESERVED->value])
            ->sum('remaining_points');
        $reserved = (int) $this->accounts->queryForTenant($tenantId)->sum('reserved_points');
        $available = $outstanding - $reserved;
        $negative = (int) $this->accounts->queryForTenant($tenantId)->where('points_balance', '<', 0)->sum('points_balance');

        return [
            'outstanding_points' => $outstanding,
            'reserved_points' => $reserved,
            'available_points' => max(0, $available),
            'negative_points' => $negative,
            'currency_id' => null,
        ];
    }

    public function aging(int $tenantId, array $filters = []): array
    {
        $buckets = [7, 30, 60, 90];
        $result = [];
        foreach ($buckets as $days) {
            $cutoff = now()->addDays($days);
            $points = (int) $this->ledger->lotQueryForTenant($tenantId)
                ->where('status', LoyaltyLotStatus::AVAILABLE->value)
                ->whereColumn('reserved_points', '<', 'remaining_points')
                ->whereNotNull('expires_at')
                ->where('expires_at', '<=', $cutoff)
                ->sum(DB::raw('remaining_points - reserved_points'));
            $result[] = ['days' => $days, 'points' => $points];
        }

        return ['buckets' => $result];
    }

    public function engagement(int $tenantId, array $filters = []): array
    {
        $activeAccounts = (int) $this->accounts->queryForTenant($tenantId)
            ->where('status', LoyaltyAccountStatus::ACTIVE->value)->count();
        $earned = (int) $this->accounts->queryForTenant($tenantId)->sum('lifetime_points_earned');
        $redeemed = abs((int) $this->ledger->transactionQueryForTenant($tenantId)
            ->where('type', LoyaltyTransactionType::REDEMPTION_DEBIT->value)->sum('points'));

        return [
            'active_accounts' => $activeAccounts,
            'lifetime_earned' => $earned,
            'lifetime_redeemed' => $redeemed,
        ];
    }

    public function reconciliation(int $tenantId): array
    {
        $run = LoyaltyReconciliationRun::where('tenant_id', $tenantId)->latest('id')->first();

        return $run === null ? ['tenant_id' => $tenantId, 'mismatches' => null] : $this->runResult($run);
    }

    public function queueReconciliation(int $tenantId, string $guard, int $actorId): array
    {
        $actorType = $guard === 'admin-api' ? 'admin' : 'tenant_admin';
        $run = DB::transaction(function () use ($tenantId, $guard, $actorType, $actorId) {
            $run = LoyaltyReconciliationRun::create(['tenant_id' => $tenantId, 'public_id' => (string) Str::uuid(),
                'requested_by_type' => $actorType, 'requested_by_id' => $actorId, 'status' => LoyaltyReconciliationRun::QUEUED]);
            $this->audit->record($tenantId, 'loyalty.reconciliation.queued', 'loyalty_reconciliation_run', $run->public_id, $guard, $actorType, $actorId);

            return $run;
        });
        try {
            ReconcileLoyaltyBalancesJob::dispatch($tenantId, (int) $run->id);
        } catch (\Throwable $error) {
            $run->refresh();
            if ((int) $run->status === LoyaltyReconciliationRun::QUEUED) {
                $run->update(['status' => LoyaltyReconciliationRun::FAILED, 'error_class' => substr($error::class, 0, 180), 'completed_at' => now()]);
            }
            report($error);
        }

        return $this->runResult($run->refresh());
    }

    public function platformReconciliationRun(string $publicId): array
    {
        return $this->runResult(LoyaltyReconciliationRun::where('public_id', $publicId)->firstOrFail());
    }

    private function runResult(LoyaltyReconciliationRun $run): array
    {
        return ['tenant_id' => (int) $run->tenant_id, 'job_id' => $run->public_id, 'status' => (int) $run->status,
            'mismatches' => $run->mismatches === null ? null : (int) $run->mismatches,
            'completed_at' => $run->completed_at?->toIso8601String()];
    }

    public function updateRiskAlert(string $publicId, int $actorId, int $status, string $reason): array
    {
        return DB::transaction(function () use ($publicId, $actorId, $status, $reason): array {
            $alert = LoyaltyRiskAlert::where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            $next = LoyaltyRiskAlertStatus::from($status);
            $previous = $alert->status;
            if ($previous === $next && (int) ($alert->resolver_id ?? $alert->assigned_id) === $actorId) {
                return ['public_id' => $alert->public_id, 'status' => $status];
            }
            if (! in_array($previous, [LoyaltyRiskAlertStatus::OPEN, LoyaltyRiskAlertStatus::INVESTIGATING], true)) {
                throw LoyaltyStateConflictException::for('invalid_state_transition');
            }
            $alert->update(['status' => $next] + ($next === LoyaltyRiskAlertStatus::INVESTIGATING
                ? ['assigned_type' => 'admin', 'assigned_id' => $actorId]
                : ['resolver_type' => 'admin', 'resolver_id' => $actorId, 'resolution_note' => $reason, 'resolved_at' => now()]));
            $this->audit->record((int) $alert->tenant_id, 'loyalty.risk.status-changed', 'loyalty_risk_alert', $alert->public_id,
                'admin-api', 'admin', $actorId, reason: $reason, before: ['status' => $previous->value], after: ['status' => $next->value]);

            return ['public_id' => $alert->public_id, 'status' => $status];
        }, 3);
    }

    public function requestExport(int $tenantId, int $actorId, int $reportType, array $filters = []): array
    {
        $export = LoyaltyExport::query()->create([
            'tenant_id' => $tenantId,
            'public_id' => (string) Str::uuid(),
            'requester_type' => 'tenant_admin',
            'requester_id' => $actorId,
            'report_type' => $reportType,
            'filters' => $filters,
            'status' => LoyaltyExportStatus::QUEUED->value,
            'storage_disk' => 'local',
            'requested_at' => now(),
            'expires_at' => now()->addDays((int) config('loyalty.export_retention_days', 7)),
        ]);
        GenerateLoyaltyExportJob::dispatch($tenantId, $export->id);
        $this->audit->record(
            $tenantId,
            'loyalty.export.requested',
            'loyalty_export',
            $export->public_id,
            'tenant-api',
            'tenant_admin',
            $actorId,
            after: ['report_type' => $reportType, 'filters' => $filters],
        );

        return ['public_id' => $export->public_id, 'status' => LoyaltyExportStatus::QUEUED->key()];
    }

    public function showExport(int $tenantId, string $exportPublicId): array
    {
        $export = $this->operations->findExportByPublicId($tenantId, $exportPublicId);
        if ($export === null) {
            return [];
        }

        return [
            'public_id' => $export->public_id,
            'status' => $export->status->key(),
            'download_available' => $export->status === LoyaltyExportStatus::COMPLETED
                && $export->expires_at?->isFuture() === true,
            'row_count' => $export->row_count,
            'expires_at' => $export->expires_at?->toIso8601String(),
        ];
    }

    public function downloadExport(int $tenantId, string $exportPublicId): array
    {
        $export = $this->operations->findExportByPublicId($tenantId, $exportPublicId);
        if ($export === null) {
            throw LoyaltyIneligibleException::for('account_not_found');
        }
        if ($export->status !== LoyaltyExportStatus::COMPLETED
            || $export->expires_at?->isPast() !== false
            || empty($export->storage_path)) {
            throw LoyaltyStateConflictException::for('invalid_state_transition');
        }

        $disk = Storage::disk($export->storage_disk);
        if (! $disk->exists($export->storage_path)) {
            throw LoyaltyStateConflictException::for('invalid_state_transition');
        }
        $actualChecksum = hash_file('sha256', $disk->path($export->storage_path));
        if (! hash_equals((string) $export->checksum, $actualChecksum)) {
            throw LoyaltyStateConflictException::for('invalid_state_transition');
        }

        return [
            'disk' => $export->storage_disk,
            'path' => $export->storage_path,
            'filename' => 'loyalty-'.$export->public_id.'.csv',
        ];
    }

    public function platformOverview(array $filters = [], int $perPage = 15): array
    {
        $tenantId = $this->tenantFilter($filters);
        $programs = LoyaltyProgram::query()->select('tenant_id')->distinct()
            ->when($tenantId, fn ($query) => $query->where('tenant_id', $tenantId));
        $lots = DB::table('loyalty_point_lots')
            ->selectRaw('tenant_id, SUM(remaining_points) outstanding_points')
            ->whereIn('status', [LoyaltyLotStatus::AVAILABLE->value, LoyaltyLotStatus::RESERVED->value])
            ->when($tenantId, fn ($query) => $query->where('tenant_id', $tenantId))
            ->groupBy('tenant_id');
        $accounts = DB::table('loyalty_accounts')
            ->selectRaw('tenant_id, SUM(reserved_points) reserved_points, SUM(CASE WHEN points_balance < 0 THEN points_balance ELSE 0 END) negative_points')
            ->when($tenantId, fn ($query) => $query->where('tenant_id', $tenantId))
            ->groupBy('tenant_id');
        $balances = DB::query()->fromSub($programs, 'programs')
            ->leftJoinSub($lots, 'lots', 'lots.tenant_id', '=', 'programs.tenant_id')
            ->leftJoinSub($accounts, 'accounts', 'accounts.tenant_id', '=', 'programs.tenant_id')
            ->selectRaw('programs.tenant_id, COALESCE(lots.outstanding_points, 0) outstanding_points, COALESCE(accounts.reserved_points, 0) reserved_points, COALESCE(accounts.negative_points, 0) negative_points');
        $rollup = DB::query()->fromSub($balances, 'balances')->selectRaw(
            'tenant_id, outstanding_points, reserved_points, negative_points, CASE WHEN outstanding_points > reserved_points THEN outstanding_points - reserved_points ELSE 0 END available_points'
        );

        $summary = DB::query()->fromSub($rollup, 'liability')->selectRaw(
            'SUM(outstanding_points) outstanding_points, SUM(reserved_points) reserved_points, SUM(available_points) available_points, SUM(negative_points) negative_points, COUNT(CASE WHEN negative_points < 0 THEN 1 END) negative_tenants'
        )->first();
        $page = $rollup->orderBy('tenant_id')->paginate(ApiPagination::limit($perPage));

        return [
            'tenants' => $page->getCollection()->map(static fn ($row): array => [
                'tenant_id' => (int) $row->tenant_id,
                'outstanding_points' => (int) $row->outstanding_points,
                'reserved_points' => (int) $row->reserved_points,
                'available_points' => (int) $row->available_points,
                'negative_points' => (int) $row->negative_points,
                'currency_id' => null,
            ]),
            'pagination' => ApiPagination::metadata($page),
            'summary' => [
                'outstanding_points' => (int) $summary->outstanding_points,
                'reserved_points' => (int) $summary->reserved_points,
                'available_points' => (int) $summary->available_points,
                'negative_points' => (int) $summary->negative_points,
                'negative_tenants' => (int) $summary->negative_tenants,
            ],
        ];
    }

    /**
     * Tenant ids owning at least one loyalty program, optionally narrowed to
     * one. Shared by the queueing action and the read-only preview so both
     * agree on what a run covers without either performing it.
     *
     * @return list<int>
     */
    public function reconcilableTenantIds(?int $tenantId = null): array
    {
        return LoyaltyProgram::query()
            ->when($tenantId, fn ($q, $id) => $q->where('tenant_id', (int) $id))
            ->distinct()
            ->pluck('tenant_id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    public function platformReconciliation(array $filters = []): array
    {
        $tenantIds = LoyaltyProgram::query()
            ->when($this->tenantFilter($filters), fn ($q, $tenantId) => $q->where('tenant_id', $tenantId))
            ->distinct()
            ->pluck('tenant_id');
        $results = $tenantIds->map(
            fn ($tenantId): array => $this->reconciliation((int) $tenantId)
        )->all();

        return [
            'tenants_checked' => count($results),
            'mismatches' => array_sum(array_column($results, 'mismatches')),
            'results' => $results,
        ];
    }

    public function platformRiskAlerts(array $filters = [], int $perPage = 15): array
    {
        $p = LoyaltyRiskAlert::query()
            ->when($this->tenantFilter($filters), fn ($q, $t) => $q->where('tenant_id', $t))
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', (int) $s))
            ->latest()->paginate(ApiPagination::limit($perPage));

        $items = collect($p->items());
        $this->attachDisplayReferences($items);

        return [
            'items' => $items->all(),
            'pagination' => ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()],
        ];
    }

    /**
     * Attach display-only `tenant_name`/`order_number` attributes so the admin
     * risk-alert table shows readable references instead of bare ids.
     *
     * Two bounded queries per page. The tenant names go through the (already
     * permitted) Tenant model with its translations; the order numbers come
     * from a query-builder lookup — the module deliberately keeps no PHP
     * import of the Order module, mirroring PriceList's FK-level discipline.
     *
     * @param  Collection<int, LoyaltyRiskAlert>  $alerts
     */
    private function attachDisplayReferences($alerts): void
    {
        if ($alerts->isEmpty()) {
            return;
        }

        $tenantNames = Tenant::query()
            ->with('translations')
            ->whereIn('id', $alerts->pluck('tenant_id')->unique()->filter()->all())
            ->get()
            ->mapWithKeys(fn (Tenant $tenant): array => [$tenant->id => $tenant->name]);

        $orderNumbers = DB::table('orders')
            ->whereIn('id', $alerts->pluck('order_id')->unique()->filter()->all())
            ->pluck('order_number', 'id');

        foreach ($alerts as $alert) {
            $alert->setAttribute('tenant_name', $tenantNames[$alert->tenant_id] ?? null);
            $alert->setAttribute(
                'order_number',
                $alert->order_id !== null ? ($orderNumbers[$alert->order_id] ?? null) : null,
            );
        }
    }

    /** Optional admin tenant scope from `tenantId` (dashboard) or `tenant_id` (legacy). */
    private function tenantFilter(array $filters): ?int
    {
        $raw = $filters['tenantId'] ?? $filters['tenant_id'] ?? null;

        return ($raw === null || $raw === '' || (int) $raw < 1) ? null : (int) $raw;
    }
}
