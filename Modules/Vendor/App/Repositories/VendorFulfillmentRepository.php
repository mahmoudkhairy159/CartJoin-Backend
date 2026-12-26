<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Repositories;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Tenant\App\Enums\TenantBranchStatus;
use Modules\Vendor\App\Contracts\VendorFulfillmentRepositoryInterface;
use Modules\Vendor\App\Models\TenantVendor;

final class VendorFulfillmentRepository extends VendorWorkspaceRepository implements VendorFulfillmentRepositoryInterface
{
    public function linkId(int $tenantId, int $vendorId): int
    {
        return (int) TenantVendor::query()->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)->firstOrFail()->id;
    }

    public function publicSchedule(int $tenantId, int $vendorId): array
    {
        return TenantVendor::query()->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)
            ->first()?->fulfillment_settings ?? [];
    }

    public function linkForSettings(int $tenantId, int $linkId, bool $forUpdate = false): TenantVendor
    {
        if ($forUpdate) {
            $this->lockStore($tenantId);
        }

        return $this->tenantLink($tenantId, $linkId, lock: $forUpdate);
    }

    public function branches(TenantVendor $link): array
    {
        return $this->assignments($link)->orderBy('branch_id')
            ->get(['branch_id', 'can_stock', 'can_fulfill'])->all();
    }

    public function allBranchesActive(int $tenantId, array $ids): bool
    {
        return DB::table('tenant_branches')->where('tenant_id', $tenantId)
            ->where('status', TenantBranchStatus::ACTIVE->value)->whereIn('id', $ids)->count() === count($ids);
    }

    public function replaceSettings(TenantVendor $link, array $branches, array $schedule): void
    {
        $this->assignments($link)->delete();
        if ($branches !== []) {
            $time = now();
            DB::table('branch_vendor_access')->insert(array_map(fn (array $branch) => [
                'tenant_id' => $link->tenant_id, 'vendor_id' => $link->vendor_id,
                'branch_id' => (int) $branch['branch_id'], 'can_stock' => (int) $branch['can_stock'],
                'can_fulfill' => (int) $branch['can_fulfill'], 'created_at' => $time, 'updated_at' => $time,
            ], $branches));
        }
        $link->fulfillment_settings = $schedule;
        $link->requires_branch_assignment = (int) ($branches !== []);
        $link->save();
    }

    private function assignments(TenantVendor $link): Builder
    {
        return DB::table('branch_vendor_access')->where('tenant_id', $link->tenant_id)->where('vendor_id', $link->vendor_id);
    }

    public function hasBranchRestrictions(int $tenantId, int $vendorId): bool
    {
        return DB::table('tenant_vendors')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)
            ->where('requires_branch_assignment', 1)->exists()
            || DB::table('branch_vendor_access')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)->exists();
    }

    /** Legacy vendors inherit the tenant location policy until assignments are configured. */
    public function scopeLocations(\Illuminate\Database\Eloquent\Builder $locations, int|Builder $vendor, bool $stock = false): \Illuminate\Database\Eloquent\Builder
    {
        $assignments = DB::table('branch_vendor_access')->selectRaw('1')
            ->whereColumn('tenant_id', 'inventory_locations.tenant_id')->where('vendor_id', '=', $vendor);
        $restricted = DB::table('tenant_vendors')->selectRaw('1')
            ->whereColumn('tenant_vendors.tenant_id', 'inventory_locations.tenant_id')
            ->where('tenant_vendors.vendor_id', '=', $vendor)->where('requires_branch_assignment', 1);
        $activeBranches = DB::table('tenant_branches')->selectRaw('1')
            ->whereColumn('tenant_branches.tenant_id', 'inventory_locations.tenant_id')
            ->whereColumn('tenant_branches.id', 'inventory_locations.tenant_branch_id')
            ->where('tenant_branches.status', TenantBranchStatus::ACTIVE->value);
        $permitted = (clone $assignments)->whereColumn('branch_id', 'inventory_locations.tenant_branch_id')
            ->where($stock ? 'can_stock' : 'can_fulfill', 1)->whereExists($activeBranches);

        return $locations->where(fn ($query) => $query
            ->where(fn ($fallback) => $fallback->whereNotExists($restricted)->whereNotExists($assignments))
            ->orWhereExists($permitted));
    }
}
