<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Repositories;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\PriceList\App\Models\PriceListVersion;

final class ContractCatalogRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return PriceListVersion::class;
    }

    public function companies(int $tenantId): Builder
    {
        return DB::table('pricing_companies')->where('tenant_id', $tenantId);
    }

    public function locations(int $tenantId): Builder
    {
        return DB::table('pricing_company_locations')->where('tenant_id', $tenantId);
    }

    public function channels(int $tenantId): Builder
    {
        return DB::table('pricing_storefront_channels')->where('tenant_id', $tenantId);
    }

    public function assortment(int $tenantId): Builder
    {
        return DB::table('pricing_product_access')->where('tenant_id', $tenantId);
    }

    public function memberships(int $tenantId): Builder
    {
        return DB::table('pricing_company_memberships')->where('pricing_company_memberships.tenant_id', $tenantId);
    }

    public function activeCustomers(int $tenantId): Builder
    {
        return DB::table('tenant_customers')->join('users', 'users.id', '=', 'tenant_customers.user_id')
            ->where('tenant_customers.tenant_id', $tenantId)->where('tenant_customers.is_active', 1)
            ->where('tenant_customers.blocked', 0)->where('users.is_guest', 0)
            ->where('users.is_active', 1)->where('users.blocked', 0)->whereNull('users.deleted_by_user_at');
    }

    public function member(int $tenantId, int $buyerId): ?object
    {
        return $this->memberships($tenantId)
            ->join('pricing_company_locations as location', 'location.id', '=', 'pricing_company_memberships.location_id')
            ->join('pricing_companies as company', 'company.id', '=', 'location.company_id')
            ->where('location.tenant_id', $tenantId)->where('company.tenant_id', $tenantId)
            ->where('pricing_company_memberships.user_id', $buyerId)
            ->whereExists($this->activeCustomers($tenantId)->where('users.id', $buyerId)->selectRaw('1'))
            ->first(['location.id as location_id', 'company.id as company_id']);
    }
}
