<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Facades\Auth;
use Modules\PriceList\App\Contracts\ContractCatalogInterface;
use Modules\PriceList\App\DTOs\ContractBuyer;
use Modules\PriceList\App\Repositories\ContractCatalogRepository;

final class ContractCatalog implements ContractCatalogInterface
{
    public function __construct(private readonly ContractCatalogRepository $catalog) {}

    public function enabled(int $tenantId): bool
    {
        return in_array((string) $tenantId, array_map('trim', explode(',', (string) config('pricelist.contract_tenants', ''))), true);
    }

    public function buyer(int $tenantId, ?int $userId, ?int $previewChannelId = null): ContractBuyer
    {
        $request = request();
        $key = "price-list.buyer.{$tenantId}.{$userId}.{$previewChannelId}";
        if ($request->route() !== null && ($cached = $request->attributes->get($key)) instanceof ContractBuyer) {
            return $cached;
        }

        $channelId = $previewChannelId === null
            ? $this->catalog->channels($tenantId)->where('host', mb_strtolower($request->getHost()))->value('id')
            : ($this->catalog->channels($tenantId)->where('id', $previewChannelId)->value('id') ?? abort(404));
        $member = $userId === null ? null : $this->catalog->member($tenantId, $userId);
        $buyer = new ContractBuyer($member?->company_id ? (int) $member->company_id : null,
            $member?->location_id ? (int) $member->location_id : null, $channelId === null ? null : (int) $channelId);
        if ($request->route() !== null) {
            $request->attributes->set($key, $buyer);
        }

        return $buyer;
    }

    public function browsing(Builder $products): Builder
    {
        $name = (string) request()->route()?->getName();
        if (preg_match('/^(tenant|admin|vendor)-api\./', $name)) {
            return $products;
        }

        $tenant = app(TenantContextInterface::class)->id();
        $user = str_starts_with($name, 'user-api.') ? Auth::guard('user-api')->user() : null;
        $buyer = $tenant === null ? new ContractBuyer(null, null, null)
            : $this->buyer($tenant, $user?->is_guest ? null : $user?->id);

        return $products->whereNotExists(function (Query $query) use ($tenant, $buyer): void {
            $query->selectRaw('1')->from('pricing_product_access')
                ->whereColumn('pricing_product_access.tenant_id', 'products.tenant_id')
                ->whereColumn('pricing_product_access.product_id', 'products.id')
                ->where(function (Query $unmatched) use ($tenant, $buyer): void {
                    if ($tenant === null) {
                        $unmatched->whereRaw('1 = 1');

                        return;
                    }
                    $unmatched->where('pricing_product_access.tenant_id', '<>', $tenant);
                    foreach (['company_id' => $buyer->companyId, 'location_id' => $buyer->locationId, 'channel_id' => $buyer->channelId] as $field => $value) {
                        $unmatched->orWhere(fn (Query $row) => $row->whereNotNull($field)
                            ->when($value !== null, fn (Query $hasId) => $hasId->where($field, '<>', $value)));
                    }
                });
        });
    }

    public function canSee(int $tenantId, int $productId, ContractBuyer $buyer): bool
    {
        $rule = $this->catalog->assortment($tenantId)->where('product_id', $productId)->first();

        return $rule === null || $buyer->matches($rule->company_id === null ? null : (int) $rule->company_id,
            $rule->location_id === null ? null : (int) $rule->location_id, $rule->channel_id === null ? null : (int) $rule->channel_id);
    }

    public function hasRestrictedProducts(int $tenantId): bool
    {
        return $this->catalog->assortment($tenantId)->exists();
    }
}
