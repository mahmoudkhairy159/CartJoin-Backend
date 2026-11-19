<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\SettlementPayout\App\Contracts\SettlementRepositoryInterface;
use Modules\SettlementPayout\App\Enums\SettlementStatus;
use Modules\SettlementPayout\App\Models\Settlement;
use Modules\Vendor\App\Models\TenantVendor;

class SettlementRepository extends CustomBaseRepository implements SettlementRepositoryInterface
{
    public function lockTenant(int $tenantId): void
    {
        abort_unless(DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first(), 404);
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
            ->where('currency_id', $currencyId)->where('status', SettlementStatus::CLOSED->value)
            ->where('carry_forward_amount', '!=', '0.00')
            ->where('period_end', '<=', CarbonImmutable::parse($before, 'UTC')->utc()->format('Y-m-d H:i:s'))
            ->whereDoesntHave('payouts')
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
            ->paginate($perPage);
    }

    public function listScopedForVendor(int $tenantId, int $vendorId, array $filters = [], int $perPage = 15, array $with = [])
    {
        return Settlement::where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->filter($filters)
            ->with($with)
            ->orderByDesc('period_end')
            ->paginate($perPage);
    }

    /**
     * Cross-tenant list for the admin surface (explicit permission required).
     */
    public function listAll(array $filters = [], int $perPage = 15, array $with = [])
    {
        return Settlement::filter($filters)
            ->with($with)
            ->orderByDesc('period_end')
            ->paginate($perPage);
    }
}
