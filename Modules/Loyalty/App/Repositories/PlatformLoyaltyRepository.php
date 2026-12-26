<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Loyalty\App\Contracts\PlatformLoyaltyRepositoryInterface;
use Modules\Loyalty\App\Enums\LoyaltyLotStatus;
use Modules\Loyalty\App\Models\LoyaltyProgram;
use Modules\Loyalty\App\Models\LoyaltyRiskAlert;
use Modules\Tenant\App\Models\Tenant;

final class PlatformLoyaltyRepository implements PlatformLoyaltyRepositoryInterface
{
    public function liabilitySummary(?int $tenantId, int $perPage): array
    {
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
        $page = $rollup->orderBy('tenant_id')->paginate($perPage);

        return [$summary, $page];
    }

    public function tenantIds(?int $tenantId): array
    {
        return LoyaltyProgram::query()
            ->when($tenantId, fn ($q, $id) => $q->where('tenant_id', (int) $id))
            ->distinct()
            ->orderBy('tenant_id')
            ->pluck('tenant_id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    public function tenantNames(array $ids): array
    {
        return $ids === [] ? [] : Tenant::query()
            ->with('translations')
            ->whereIn('id', $ids)
            ->get()
            ->mapWithKeys(fn (Tenant $tenant): array => [$tenant->id => $tenant->name])
            ->all();
    }

    public function riskAlerts(?int $tenantId, ?int $status, int $perPage): LengthAwarePaginator
    {
        return LoyaltyRiskAlert::query()
            ->when($tenantId, fn ($q, $id) => $q->where('tenant_id', $id))
            ->when($status, fn ($q, $value) => $q->where('status', $value))
            ->latest()->orderByDesc('id')->paginate($perPage);
    }

    public function orderNumbers(array $ids): array
    {
        return $ids === [] ? [] : DB::table('orders')
            ->whereIn('id', $ids)
            ->get(['id', 'tenant_id', 'order_number'])
            ->mapWithKeys(fn ($row): array => [(int) $row->id => [
                'tenant_id' => (int) $row->tenant_id,
                'order_number' => $row->order_number,
            ]])->all();
    }
}
