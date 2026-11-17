<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Repositories;

use App\Exceptions\Tenancy\TenantNotResolvable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Tenant\App\Models\TenantSetting;
use Prettus\Repository\Eloquent\BaseRepository;

final class CommercePolicyRepository extends BaseRepository
{
    public function model(): string
    {
        return TenantSetting::class;
    }

    public function marketplaceEnabled(int $tenantId): bool
    {
        // A missing configuration cannot enable third-party sales.
        return (bool) ($this->model->newQuery()->where('tenant_id', $tenantId)->value('vendor_marketplace_enabled') ?? false);
    }

    public function vendorApproved(int $tenantId, int $vendorId): bool
    {
        return DB::table('tenant_vendors as tv')->join('vendors as v', 'v.id', '=', 'tv.vendor_id')
            ->where('tv.tenant_id', $tenantId)->where('tv.vendor_id', $vendorId)
            ->where('tv.status', 2)->where('v.is_active', 1)->exists();
    }

    public function lockTenant(int $tenantId): void
    {
        if (DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first() === null) {
            throw new TenantNotResolvable;
        }
    }

    public function downgradeBlockers(int $tenantId): array
    {
        return array_filter([
            'approved_vendors' => DB::table('tenant_vendors')->where('tenant_id', $tenantId)->where('status', 2)->count(),
            'active_vendor_products' => DB::table('products')->where('tenant_id', $tenantId)->whereNotNull('vendor_id')->where('status', 2)->count(),
            'open_vendor_orders' => DB::table('orders')->where('tenant_id', $tenantId)->whereNotNull('vendor_id')->whereNotIn('status', ['delivered', 'cancelled'])->count(),
            'open_vendor_returns' => DB::table('return_requests as rr')->join('orders as o', 'o.id', '=', 'rr.order_id')
                ->where('rr.tenant_id', $tenantId)->where('o.tenant_id', $tenantId)->whereNotNull('o.vendor_id')->whereIn('rr.status', [1, 2, 4, 5])->count(),
            'unresolved_vendor_refunds' => DB::table('refunds as r')->join('orders as o', 'o.id', '=', 'r.order_id')
                ->where('r.tenant_id', $tenantId)->where('o.tenant_id', $tenantId)->whereNotNull('o.vendor_id')->where('r.status', '<>', 3)->count(),
            'unsettled_statements' => DB::table('settlements')->where('tenant_id', $tenantId)->where('status', '<>', 5)->count(),
            'unresolved_payouts' => DB::table('payouts')->where('tenant_id', $tenantId)->whereNotIn('status', [4, 6])->count(),
            'unsettled_commissions' => DB::table('order_item_commissions')->where('tenant_id', $tenantId)->whereIn('status', [1, 2])->count(),
        ], fn ($count) => $count > 0);
    }

    public function scopePublicOffers(Builder $query): Builder
    {
        return $query->where(function (Builder $q): void {
            $q->whereNull('products.vendor_id')->orWhere(function (Builder $vendor): void {
                $vendor->whereExists(fn ($sub) => $sub->selectRaw('1')->from('tenant_settings as mode_settings')
                    ->whereColumn('mode_settings.tenant_id', 'products.tenant_id')->where('mode_settings.vendor_marketplace_enabled', 1))
                    ->whereExists(fn ($sub) => $sub->selectRaw('1')->from('tenant_vendors as mode_tv')->join('vendors as mode_v', 'mode_v.id', '=', 'mode_tv.vendor_id')
                        ->whereColumn('mode_tv.tenant_id', 'products.tenant_id')->whereColumn('mode_tv.vendor_id', 'products.vendor_id')
                        ->where('mode_tv.status', 2)->where('mode_v.is_active', 1));
            });
        });
    }
}
