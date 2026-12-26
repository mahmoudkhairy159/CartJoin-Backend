<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Repositories;

use App\Support\ApiPagination;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\SettlementPayout\App\Contracts\SettlementRepositoryInterface;
use Modules\SettlementPayout\App\DTOs\SettlementGenerationData;
use Modules\SettlementPayout\App\Enums\PayoutStatus;
use Modules\SettlementPayout\App\Enums\SettlementStatus;
use Modules\SettlementPayout\App\Models\Settlement;
use Modules\Vendor\App\Models\TenantVendor;

class SettlementRepository extends CustomBaseRepository implements SettlementRepositoryInterface
{
    public function latestNumber(int $tenantId): ?string
    {
        return Settlement::where('tenant_id', $tenantId)->whereNotNull('settlement_number')->orderByDesc('id')->value('settlement_number');
    }

    public function persist(Settlement $record): void
    {
        $record->save();
    }

    public function findExactPeriod(SettlementGenerationData $data): ?Settlement
    {
        return Settlement::where('tenant_id', $data->tenantId)
            ->where('vendor_id', $data->vendorId)
            ->where('currency_id', $data->currencyId)
            ->where('period_start', CarbonImmutable::parse($data->period->start, 'UTC')->format('Y-m-d H:i:s'))
            ->where('period_end', CarbonImmutable::parse($data->period->end, 'UTC')->format('Y-m-d H:i:s'))
            ->first();
    }

    /** @return array<int, string> */
    public function deliveryTimes(int $tenantId, array $orderIds): array
    {
        $delivered = DB::table('order_status_history as h')
            ->whereIn('h.order_id', $orderIds)->where('h.tenant_id', $tenantId)
            ->where('h.to_status', 'delivered')->groupBy('h.order_id')
            ->selectRaw('h.order_id, MAX(h.created_at) as delivered_at')
            ->pluck('delivered_at', 'h.order_id')->filter()->all();
        $missing = array_diff($orderIds, array_keys($delivered));
        if ($missing === []) {
            return $delivered;
        }

        return $delivered + DB::table('orders')->whereIn('id', $missing)->where('tenant_id', $tenantId)
            ->whereNotNull('settlement_completed_at')->pluck('settlement_completed_at', 'id')->all();
    }

    public function lockTenant(int $tenantId): void
    {
        abort_unless(DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first(), 404);
    }

    public function hasTenantFinancialHistory(int $tenantId): bool
    {
        $connection = DB::connection();
        $schema = $connection->getSchemaBuilder();
        foreach (['settlements', 'payout_reconciliation_imports', 'settlement_finance_exceptions', 'settlement_payment_evidence'] as $table) {
            if ($schema->hasTable($table) && $connection->table($table)->where('tenant_id', $tenantId)->exists()) {
                return true;
            }
        }

        return false;
    }

    public function unpostedPayoutReturns(int $tenantId, int $vendorId, int $currencyId, string $end): iterable
    {
        return DB::table('payout_return_postings as r')->where('r.tenant_id', $tenantId)->where('r.vendor_id', $vendorId)
            ->where('r.currency_id', $currencyId)->where('r.recorded_at', '<', CarbonImmutable::parse($end, 'UTC')->utc()->toDateTimeString())
            ->whereNotExists(function ($used): void {
                $used->selectRaw('1')->from('settlement_lines as l')->whereColumn('l.tenant_id', 'r.tenant_id')
                    ->where('l.source_type', 'payout_return')->whereColumn('l.source_id', 'r.id');
            })->orderBy('r.id')->cursor();
    }

    public function earlierClosedPeriods(int $tenantId, int $vendorId, int $currencyId, string $before): LazyCollection
    {
        return Settlement::query()->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)->where('currency_id', $currencyId)
            ->whereNotNull('closed_at')->whereIn('status', [...SettlementStatus::immutable(), SettlementStatus::DISPUTED->value])
            ->where('period_end', '<=', CarbonImmutable::parse($before, 'UTC')->utc()->format('Y-m-d H:i:s'))
            ->whereColumn('period_start', '<', 'period_end')
            ->orderBy('period_start')->orderBy('id')->select(['period_start', 'period_end'])->lazy(100);
    }

    public function pendingCarries(int $tenantId, int $vendorId, int $currencyId, string $before): LazyCollection
    {
        return Settlement::query()->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)
            ->where('currency_id', $currencyId)->whereNotNull('closed_at')
            ->where('period_end', '<=', CarbonImmutable::parse($before, 'UTC')->utc()->format('Y-m-d H:i:s'))
            ->where(function (Builder $carry): void {
                $carry->where(function (Builder $automatic): void {
                    $automatic->where('status', SettlementStatus::CLOSED->value)
                        ->where('carry_forward_amount', '!=', '0.00')->whereDoesntHave('payouts');
                })->orWhere(function (Builder $released): void {
                    $released->whereIn('status', [SettlementStatus::CLOSED->value, SettlementStatus::PAYOUT_PENDING->value])
                        ->whereNotNull('balance_rolled_forward_at')
                        ->whereDoesntHave('payouts', fn (Builder $payouts) => $payouts->where('status', '<>', PayoutStatus::CANCELLED->value));
                });
            })
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('settlement_lines as carried')
                ->whereColumn('carried.tenant_id', 'settlements.tenant_id')
                ->whereColumn('carried.source_id', 'settlements.id')->where('carried.source_type', 'carry_forward'))
            ->lockForUpdate()->lazyById(200);
    }

    /** Central admin read; authorization is enforced by the admin controller. */
    public function findForAdmin(int $id, array $with = []): ?Settlement
    {
        return Settlement::query()->with($with)->find($id);
    }

    public function model(): string
    {
        return Settlement::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    /**
     * Correlated subquery resolving the `tenant_vendors` row id for the
     * statement's vendor, within the tenant the surrounding query is already
     * scoped to. The dashboard's vendor link targets `/tenant-vendors/{id}`,
     * which takes the association id, not the `vendors.id` the rows carry.
     *
     * A subquery rather than a join: a join risks row multiplication and an
     * `id` collision with the paginator. Deliberately not a relation either —
     * a `hasOne(TenantVendor, 'vendor_id', 'vendor_id')` carries no tenant
     * scope and would resolve an arbitrary tenant's row when lazy-loaded.
     *
     * Note the mandatory `select('settlements.*')` at every call site:
     * `addSelect()` on a query whose `columns` is still null makes the
     * subquery the *only* selected column, silently emptying the payload.
     */
    private static function tenantVendorIdSubquery(int $tenantId): Builder
    {
        return TenantVendor::query()
            ->select('id')
            ->whereColumn('tenant_vendors.vendor_id', 'settlements.vendor_id')
            ->where('tenant_vendors.tenant_id', $tenantId)
            ->limit(1);
    }

    public function findScoped(int $tenantId, int $id, array $with = []): ?Settlement
    {
        return Settlement::where('tenant_id', $tenantId)
            ->where('id', $id)
            ->select('settlements.*')
            ->addSelect(['tenant_vendor_id' => self::tenantVendorIdSubquery($tenantId)])
            ->with($with)
            ->first();
    }

    public function findScopedForVendor(int $tenantId, int $vendorId, int $id, array $with = []): ?Settlement
    {
        return Settlement::where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('id', $id)
            ->with($with)
            ->first();
    }

    public function lockScoped(int $tenantId, int $id): ?Settlement
    {
        return Settlement::where('tenant_id', $tenantId)
            ->where('id', $id)
            ->lockForUpdate()
            ->first();
    }

    /**
     * Detect any overlapping statement for the same tenant/vendor/currency.
     * Returns the colliding statement if one exists (exact duplicates are
     * rejected by the unique index; overlaps are rejected here).
     */
    public function findOverlap(
        int $tenantId,
        int $vendorId,
        int $currencyId,
        string $periodStart,
        string $periodEnd,
        ?int $excludeId = null,
    ): ?Settlement {
        $query = Settlement::where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('currency_id', $currencyId)
            ->where('period_start', '<', CarbonImmutable::parse($periodEnd, 'UTC')->utc()->format('Y-m-d H:i:s'))
            ->where('period_end', '>', CarbonImmutable::parse($periodStart, 'UTC')->utc()->format('Y-m-d H:i:s'));

        if ($excludeId !== null) {
            $query->where('id', '!=', $excludeId);
        }

        return $query->orderBy('period_start')->orderBy('id')->first();
    }

    public function findLastClosed(int $tenantId, int $vendorId, int $currencyId): ?Settlement
    {
        return Settlement::where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('currency_id', $currencyId)
            ->whereIn('status', SettlementStatus::immutable())
            ->orderByDesc('period_end')
            ->first();
    }

    public function listScoped(int $tenantId, array $filters = [], int $perPage = 15, array $with = [])
    {
        return Settlement::where('tenant_id', $tenantId)
            ->select('settlements.*')
            ->addSelect(['tenant_vendor_id' => self::tenantVendorIdSubquery($tenantId)])
            ->filter($filters)
            ->with($with)
            ->orderByDesc('period_end')
            ->paginate(ApiPagination::limit($perPage));
    }

    public function listScopedForVendor(int $tenantId, int $vendorId, array $filters = [], int $perPage = 15, array $with = [])
    {
        return Settlement::where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->filter($filters)
            ->with($with)
            ->orderByDesc('period_end')
            ->paginate(ApiPagination::limit($perPage));
    }

    /**
     * Cross-tenant list for the admin surface (explicit permission required).
     */
    public function listAll(array $filters = [], int $perPage = 15, array $with = [])
    {
        return Settlement::filter($filters)
            ->with($with)
            ->orderByDesc('period_end')
            ->paginate(ApiPagination::limit($perPage));
    }

    public function reload(Settlement $statement): Settlement
    {
        return Settlement::query()->where('tenant_id', $statement->tenant_id)
            ->where('vendor_id', $statement->vendor_id)->where('currency_id', $statement->currency_id)
            ->findOrFail($statement->id);
    }
}
