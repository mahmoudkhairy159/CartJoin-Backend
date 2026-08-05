<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Loyalty\App\Contracts\LoyaltyAccountRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyLedgerRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyReportingServiceInterface;
use Modules\Loyalty\App\Contracts\LoyaltyOperationsRepositoryInterface;
use Modules\Loyalty\App\Enums\LoyaltyExportStatus;
use Modules\Loyalty\App\Enums\LoyaltyLotStatus;
use Modules\Loyalty\App\Jobs\GenerateLoyaltyExportJob;
use Modules\Loyalty\App\Models\LoyaltyExport;

/**
 * Liability/aging/engagement reports, zero-difference reconciliation alerts,
 * queued exports with tenant-isolated storage and formula neutralization.
 */
final class LoyaltyReportingService implements LoyaltyReportingServiceInterface
{
    public function __construct(
        private LoyaltyAccountRepositoryInterface $accounts,
        private LoyaltyLedgerRepositoryInterface $ledger,
        private LoyaltyOperationsRepositoryInterface $operations,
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
        $activeAccounts = (int) $this->accounts->queryForTenant($tenantId)->count();
        $earned = (int) $this->ledger->transactionQueryForTenant($tenantId)->where('points', '>', 0)->sum('points');
        $redeemed = (int) abs((float) $this->ledger->transactionQueryForTenant($tenantId)->where('points', '<', 0)->sum('points'));

        return [
            'active_accounts' => $activeAccounts,
            'lifetime_earned' => $earned,
            'lifetime_redeemed' => $redeemed,
        ];
    }

    public function reconciliation(int $tenantId): array
    {
        return app(LoyaltyReconciliationService::class)->reconcileTenant($tenantId);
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
            'status' => LoyaltyExportStatus::from($export->status)->key(),
            'storage_path' => $export->storage_path,
            'row_count' => $export->row_count,
            'expires_at' => $export->expires_at?->toIso8601String(),
        ];
    }

    public function platformOverview(array $filters = []): array
    {
        $tenants = \Modules\Loyalty\App\Models\LoyaltyProgram::query()
            ->select('tenant_id')
            ->distinct()->pluck('tenant_id');
        $overview = [];
        foreach ($tenants as $tenantId) {
            $overview[] = array_merge(['tenant_id' => $tenantId], $this->liability((int) $tenantId));
        }

        return ['tenants' => $overview];
    }

    public function platformReconciliation(array $filters = []): array
    {
        return ['summary' => 'platform reconciliation aggregation placeholder'];
    }

    public function platformRiskAlerts(array $filters = [], int $perPage = 15): array
    {
        $p = \Modules\Loyalty\App\Models\LoyaltyRiskAlert::query()
            ->when($filters['tenant_id'] ?? null, fn ($q, $t) => $q->where('tenant_id', $t))
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', (int) $s))
            ->latest()->paginate($perPage);

        return [
            'items' => $p->items(),
            'pagination' => ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()],
        ];
    }
}
