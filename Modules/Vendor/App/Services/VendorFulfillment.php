<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Tenant\App\Enums\TenantBranchStatus;
use Modules\Vendor\App\Models\TenantVendor;

final class VendorFulfillment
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

    public function settings(int $tenantId, int $linkId): array
    {
        $link = TenantVendor::query()->where('tenant_id', $tenantId)->findOrFail($linkId);

        return ($link->fulfillment_settings ?? []) + ['branches' => DB::table('branch_vendor_access')
            ->where('tenant_id', $tenantId)->where('vendor_id', $link->vendor_id)
            ->orderBy('branch_id')->get(['branch_id', 'can_stock', 'can_fulfill'])->all()];
    }

    public function replace(int $tenantId, int $linkId, array $data): array
    {
        return DB::transaction(function () use ($tenantId, $linkId, $data): array {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
            $link = TenantVendor::query()->where('tenant_id', $tenantId)->lockForUpdate()->findOrFail($linkId);
            $branches = $data['branches'];
            $ids = array_column($branches, 'branch_id');
            abort_unless(DB::table('tenant_branches')->where('tenant_id', $tenantId)
                ->where('status', TenantBranchStatus::ACTIVE->value)->whereIn('id', $ids)->count() === count($ids), 404);

            foreach ($data['hours'] ?? [] as $window) {
                if ($window['opens'] === $window['closes']) {
                    throw ValidationException::withMessages(['hours' => __('vendor::fulfillment.invalid-hours')]);
                }
            }

            DB::table('branch_vendor_access')->where('tenant_id', $tenantId)->where('vendor_id', $link->vendor_id)->delete();
            foreach ($branches as $branch) {
                DB::table('branch_vendor_access')->insert([
                    'tenant_id' => $tenantId, 'vendor_id' => $link->vendor_id, 'branch_id' => (int) $branch['branch_id'],
                    'can_stock' => (int) $branch['can_stock'], 'can_fulfill' => (int) $branch['can_fulfill'],
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            unset($data['branches']);
            $link->fulfillment_settings = $data;
            $link->requires_branch_assignment = (int) ($branches !== []);
            $link->save();
            app(\Modules\AuditLog\App\Contracts\AuditLogServiceInterface::class)->recordTransactional(
                $tenantId, 'tenant_vendor.fulfillment_updated', $link, [], auth('tenant-api')->user(),
            );

            return $this->settings($tenantId, $linkId);
        }, 3);
    }

    public function unavailableReason(int $tenantId, int $vendorId, array $address): ?string
    {
        $settings = $this->publicSchedule($tenantId, $vendorId);
        $areas = $settings['delivery_areas'] ?? [];
        if ($areas !== [] && ! collect($areas)->contains(fn (array $area) =>
            strcasecmp($area['country'], (string) ($address['country'] ?? '')) === 0
            && (empty($area['city']) || mb_strtolower(trim($area['city'])) === mb_strtolower(trim((string) ($address['city'] ?? '')))))) {
            return __('vendor::fulfillment.outside-area');
        }

        $hours = $settings['hours'] ?? null;
        if ($hours === null) {
            return null;
        }
        $now = now($settings['timezone'] ?? 'UTC');
        $day = $now->dayOfWeekIso;
        $previousDay = $day === 1 ? 7 : $day - 1;
        $time = $now->format('H:i');
        $open = collect($hours)->contains(function (array $window) use ($day, $previousDay, $time): bool {
            $overnight = $window['opens'] > $window['closes'];

            return ((int) $window['day'] === $day && $time >= $window['opens'] && ($overnight || $time < $window['closes']))
                || ($overnight && (int) $window['day'] === $previousDay && $time < $window['closes']);
        });

        return $open ? null : __('vendor::fulfillment.closed');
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
