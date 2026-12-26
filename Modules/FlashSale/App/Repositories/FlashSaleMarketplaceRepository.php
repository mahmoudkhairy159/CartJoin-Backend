<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Repositories;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\FlashSale\App\Contracts\FlashSaleMarketplaceRepositoryInterface;
use Modules\FlashSale\App\Enums\FlashSaleStatus;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Models\FlashSaleProposal;
use Modules\Product\App\Models\ProductVariant;
use Modules\Vendor\App\Enums\TenantVendorStatus;

final class FlashSaleMarketplaceRepository extends CustomBaseRepository implements FlashSaleMarketplaceRepositoryInterface
{
    public function model(): string
    {
        return FlashSaleProposal::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function campaigns(int $tenantId): Builder
    {
        return FlashSale::query()->where('tenant_id', $tenantId)->whereNull('archived_at');
    }

    public function proposals(int $tenantId, ?int $campaignId = null, ?int $vendorId = null): Builder
    {
        return FlashSaleProposal::query()->where('tenant_id', $tenantId)
            ->when($campaignId !== null, fn (Builder $q) => $q->where('flash_sale_id', $campaignId))
            ->when($vendorId !== null, fn (Builder $q) => $q->where('vendor_id', $vendorId));
    }

    public function noticeCampaigns(DateTimeInterface $at, ?int $tenantId = null): Builder
    {
        $recent = now('UTC')->setTimestamp($at->getTimestamp())->subHour();
        $terminal = [FlashSaleStatus::ENDED->value, FlashSaleStatus::CANCELLED->value];

        return FlashSale::query()->whereNull('archived_at')->whereNotNull('published_at')
            ->when($tenantId !== null, fn (Builder $query) => $query->where('tenant_id', $tenantId))
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $window) => $window->whereNotIn('status', $terminal)->where('starts_at', '<=', $at)->where('ends_at', '>=', $recent))
                ->orWhere(fn (Builder $closed) => $closed->whereIn('status', $terminal)->where('updated_at', '>=', $recent)));
    }

    public function lockTenant(int $tenantId): void
    {
        abort_unless(DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first(['id']), 404);
    }

    public function approvedLink(int $tenantId, int $vendorId): bool
    {
        return DB::table('tenant_vendors')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)
            ->where('status', TenantVendorStatus::APPROVED->value)
            ->whereExists(fn (QueryBuilder $vendor) => $vendor->selectRaw('1')->from('vendors as v')
                ->whereColumn('v.id', 'tenant_vendors.vendor_id')->where('v.is_active', 1))
            ->lockForUpdate()->first(['id']) !== null;
    }

    public function vendorVariant(int $tenantId, int $vendorId, int $variantId): ?ProductVariant
    {
        return ProductVariant::query()->whereKey($variantId)->where('tenant_id', $tenantId)->where('is_active', 1)
            ->whereHas('product', fn (Builder $product) => $product->where('products.tenant_id', $tenantId)
                ->where('vendor_id', $vendorId)->published())->first(['price']);
    }

    public function submitProposal(array $attributes): FlashSaleProposal
    {
        $proposal = new FlashSaleProposal($attributes);
        if (! $proposal->save()) {
            throw new \DomainException('Flash sale proposal could not be created.');
        }

        return $proposal;
    }

    public function updateProposal(FlashSaleProposal $proposal, array $changes): void
    {
        if (! $proposal->update($changes)) {
            throw new \DomainException('Flash sale proposal could not be updated.');
        }
    }
}
