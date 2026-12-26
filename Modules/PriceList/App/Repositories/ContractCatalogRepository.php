<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Repositories;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\PriceList\App\Contracts\ContractCatalogRepositoryInterface;
use Modules\PriceList\App\DTOs\ContractBuyer;
use Modules\PriceList\App\Models\PriceListVersion;

final class ContractCatalogRepository extends CustomBaseRepository implements ContractCatalogRepositoryInterface
{
    public function model(): string
    {
        return PriceListVersion::class;
    }

    private function companies(int $tenantId): Builder
    {
        return DB::table('pricing_companies')->where('tenant_id', $tenantId);
    }

    private function locations(int $tenantId): Builder
    {
        return DB::table('pricing_company_locations')->where('tenant_id', $tenantId);
    }

    private function channels(int $tenantId): Builder
    {
        return DB::table('pricing_storefront_channels')->where('tenant_id', $tenantId);
    }

    private function assortment(int $tenantId): Builder
    {
        return DB::table('pricing_product_access')->where('tenant_id', $tenantId);
    }

    private function memberships(int $tenantId): Builder
    {
        return DB::table('pricing_company_memberships')->where('pricing_company_memberships.tenant_id', $tenantId);
    }

    private function activeCustomers(int $tenantId): Builder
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

    public function channelId(int $tenantId, ?int $previewId, string $host): ?int
    {
        $query = $this->channels($tenantId);
        $id = ($previewId === null ? $query->where('host', $host) : $query->where('id', $previewId))->value('id');

        return $id === null ? null : (int) $id;
    }

    public function browsing(EloquentBuilder $products, ?int $tenant, ContractBuyer $buyer): EloquentBuilder
    {
        return $products->whereNotExists(function (Builder $query) use ($tenant, $buyer): void {
            $query->selectRaw('1')->from('pricing_product_access')
                ->whereColumn('pricing_product_access.tenant_id', 'products.tenant_id')
                ->whereColumn('pricing_product_access.product_id', 'products.id')
                ->where(function (Builder $unmatched) use ($tenant, $buyer): void {
                    if ($tenant === null) {
                        $unmatched->whereRaw('1 = 1');

                        return;
                    }
                    $unmatched->where('pricing_product_access.tenant_id', '<>', $tenant);
                    foreach (['company_id' => $buyer->companyId, 'location_id' => $buyer->locationId, 'channel_id' => $buyer->channelId] as $field => $value) {
                        $unmatched->orWhere(fn (Builder $row) => $row->whereNotNull($field)
                            ->when($value !== null, fn (Builder $hasId) => $hasId->where($field, '<>', $value)));
                    }
                });
        });
    }

    public function productRule(int $tenantId, int $productId): ?object
    {
        return $this->assortment($tenantId)->where('product_id', $productId)->first();
    }

    public function hasRules(int $tenantId): bool
    {
        return $this->assortment($tenantId)->exists();
    }

    public function overview(int $tenantId): array
    {
        return [
            'companies' => $this->companies($tenantId)->orderBy('name')->get(['id', 'name']),
            'locations' => $this->locations($tenantId)->orderBy('name')->get(['id', 'name', 'company_id']),
            'channels' => $this->channels($tenantId)->orderBy('name')->get(['id', 'name', 'host']),
            'memberships' => $this->memberships($tenantId)->orderByDesc('id')->limit(100)->get(['user_id', 'location_id']),
            'assortment' => $this->assortment($tenantId)->orderByDesc('id')->limit(100)->get(['product_id', 'company_id', 'location_id', 'channel_id']),
        ];
    }

    public function lockTenant(int $tenantId): bool
    {
        return DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first() !== null;
    }

    public function removeMember(int $tenantId, int $userId): int
    {
        return $this->memberships($tenantId)->where('user_id', $userId)->delete();
    }

    public function removeRule(int $tenantId, int $productId): int
    {
        return $this->assortment($tenantId)->where('product_id', $productId)->delete();
    }

    public function hasCompany(int $tenantId, int $companyId): bool
    {
        return $this->companies($tenantId)->where('id', $companyId)->exists();
    }

    public function location(int $tenantId, int $locationId): ?object
    {
        return $this->locations($tenantId)->where('id', $locationId)->first();
    }

    public function hasChannel(int $tenantId, int $channelId): bool
    {
        return $this->channels($tenantId)->where('id', $channelId)->exists();
    }

    public function hasCustomer(int $tenantId, int $userId): bool
    {
        return $this->activeCustomers($tenantId)->where('users.id', $userId)->exists();
    }

    public function hasProduct(int $tenantId, int $productId): bool
    {
        return DB::table('products')->where('tenant_id', $tenantId)->where('id', $productId)->exists();
    }

    public function storeCompany(int $tenantId, string $name): array
    {
        return $this->storeNamed($tenantId, 'pricing_companies', ['name' => $name]);
    }

    public function storeChannel(int $tenantId, string $host, string $name): array
    {
        return $this->storeNamed($tenantId, 'pricing_storefront_channels', ['host' => $host], ['name' => $name]);
    }

    public function storeLocation(int $tenantId, int $companyId, string $name): array
    {
        return $this->storeNamed($tenantId, 'pricing_company_locations', ['company_id' => $companyId, 'name' => $name]);
    }

    private function storeNamed(int $tenantId, string $table, array $key, array $values = []): array
    {
        $identity = ['tenant_id' => $tenantId, ...$key];
        $row = DB::table($table)->where($identity)->first();
        if ($row !== null) {
            if ($values !== []) {
                DB::table($table)->where($identity)->update([...$values, 'updated_at' => now()]);
            }

            return ['id' => (int) $row->id];
        }

        return ['id' => DB::table($table)->insertGetId([...$identity, ...$values, 'created_at' => now(), 'updated_at' => now()])];
    }

    public function storeMember(int $tenantId, int $userId, int $locationId, DateTimeInterface $now): void
    {
        DB::table('pricing_company_memberships')->upsert(
            [['tenant_id' => $tenantId, 'user_id' => $userId, 'location_id' => $locationId, 'created_at' => $now, 'updated_at' => $now]],
            ['tenant_id', 'user_id'], ['location_id', 'updated_at'],
        );
    }

    public function storeRule(int $tenantId, int $productId, array $target, DateTimeInterface $now): void
    {
        $target = Arr::only($target, ['company_id', 'location_id', 'channel_id']);
        DB::table('pricing_product_access')->upsert(
            [['tenant_id' => $tenantId, 'product_id' => $productId, ...$target, 'created_at' => $now, 'updated_at' => $now]],
            ['tenant_id', 'product_id'], [...array_keys($target), 'updated_at'],
        );
    }
}
