<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Repositories;

use App\Support\ApiPagination;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\SettlementPayout\App\Contracts\TenantVendorSettlementSettingRepositoryInterface;
use Modules\SettlementPayout\App\Models\TenantVendorSettlementSetting;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;

class TenantVendorSettlementSettingRepository extends CustomBaseRepository implements TenantVendorSettlementSettingRepositoryInterface
{
    public function approved(int $tenantId, int $vendorId): bool
    {
        return DB::table('tenant_vendors')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)
            ->where('status', TenantVendorStatus::APPROVED->value)->exists();
    }

    public function eligibleForTransfer(int $tenantId, int $vendorId, bool $lock): bool
    {
        // Match the vendor lifecycle lock order before authorizing the payout.
        $vendor = DB::table('vendors')->where('id', $vendorId)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first(['is_active']);
        $link = DB::table('tenant_vendors')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first(['status']);

        return (int) ($vendor->is_active ?? 0) === 1 && (int) ($link->status ?? 0) === TenantVendorStatus::APPROVED->value;
    }

    public function model(): string
    {
        return TenantVendorSettlementSetting::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    /**
     * Correlated subquery resolving the `tenant_vendors` row id for the
     * setting's vendor, within the tenant the surrounding query is already
     * scoped to. The dashboard's vendor link targets `/tenant-vendors/{id}`,
     * which takes the association id, not the `vendors.id` the rows carry.
     *
     * A subquery rather than a join: a join risks row multiplication and an
     * `id` collision with the paginator. Deliberately not a relation either —
     * a `hasOne(TenantVendor, 'vendor_id', 'vendor_id')` carries no tenant
     * scope and would resolve an arbitrary tenant's row when lazy-loaded.
     *
     * Note the mandatory `select('tenant_vendor_settlement_settings.*')` at
     * every call site: `addSelect()` on a query whose `columns` is still null
     * makes the subquery the *only* selected column, emptying the payload.
     */
    private static function tenantVendorIdSubquery(int $tenantId): Builder
    {
        return TenantVendor::query()
            ->select('id')
            ->whereColumn('tenant_vendors.vendor_id', 'tenant_vendor_settlement_settings.vendor_id')
            ->where('tenant_vendors.tenant_id', $tenantId)
            ->limit(1);
    }

    public function findForRelationship(int $tenantId, int $vendorId, array $with = []): ?TenantVendorSettlementSetting
    {
        return TenantVendorSettlementSetting::where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->select('tenant_vendor_settlement_settings.*')
            ->addSelect(['tenant_vendor_id' => self::tenantVendorIdSubquery($tenantId)])
            ->with($with)
            ->first();
    }

    public function lockForRelationship(int $tenantId, int $vendorId): ?TenantVendorSettlementSetting
    {
        return TenantVendorSettlementSetting::where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->lockForUpdate()
            ->first();
    }

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15, array $with = []): LengthAwarePaginator
    {
        return TenantVendorSettlementSetting::where('tenant_id', $tenantId)
            ->select('tenant_vendor_settlement_settings.*')
            ->addSelect(['tenant_vendor_id' => self::tenantVendorIdSubquery($tenantId)])
            ->with($with)
            ->filter($filters)
            ->orderByDesc('updated_at')
            ->paginate(ApiPagination::limit($perPage));
    }

    public function saveTerms(TenantVendorSettlementSetting $setting, array $attributes): TenantVendorSettlementSetting
    {
        $setting->fill($attributes)->save();

        return TenantVendorSettlementSetting::query()->where('tenant_id', $setting->tenant_id)
            ->where('vendor_id', $setting->vendor_id)->findOrFail($setting->id);
    }

    public function advanceSchedule(TenantVendorSettlementSetting $setting, CarbonImmutable $through): void
    {
        $setting->schedule_closed_through = $through;
        TenantVendorSettlementSetting::withoutTimestamps(fn () => $setting->save());
    }
}
