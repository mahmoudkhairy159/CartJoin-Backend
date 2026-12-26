<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\FlashSale\App\Contracts\FlashSaleRepositoryInterface;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Models\FlashSaleProduct;
use Modules\FlashSale\App\Models\FlashSaleProposal;

class FlashSaleRepository extends CustomBaseRepository implements FlashSaleRepositoryInterface
{
    public function model(): string
    {
        return FlashSale::class;
    }

    protected function fileFields(): array
    {
        return ['image' => 'image'];
    }

    public function overlappingVariant(FlashSale $sale, array $variantIds): ?int
    {
        if ($variantIds === []) {
            return null;
        }

        $variantId = FlashSaleProduct::query()
            ->where('tenant_id', $sale->tenant_id)
            ->whereIn('variant_id', $variantIds)
            ->where('is_active', 1)
            ->whereNull('archived_at')
            ->whereHas('flashSale', fn ($query) => $query->published()
                ->where('tenant_id', $sale->tenant_id)
                ->whereKeyNot($sale->getKey())
                ->where('starts_at', '<', $sale->ends_at)
                ->where('ends_at', '>', $sale->starts_at))
            ->orderBy('variant_id')
            ->value('variant_id');

        return $variantId === null ? null : (int) $variantId;
    }

    public function slugExists(int $tenantId, string $locale, string $slug, ?int $exceptId): bool
    {
        return FlashSale::query()->where('tenant_id', $tenantId)
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->whereTranslation('slug', $slug, $locale)->exists();
    }

    public function lockSale(FlashSale $sale): FlashSale
    {
        $this->lockTenant((int) $sale->tenant_id);

        return FlashSale::query()->where('tenant_id', $sale->tenant_id)->whereKey($sale->id)->lockForUpdate()->firstOrFail();
    }

    public function lockTenant(int $tenantId): void
    {
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
    }

    public function inTenant(int $tenantId): Builder
    {
        return FlashSale::query()->where('tenant_id', $tenantId);
    }

    public function publishedCampaigns(): Builder
    {
        return FlashSale::query()->published();
    }

    public function hasProposals(FlashSale $sale): bool
    {
        return FlashSaleProposal::query()->where('tenant_id', $sale->tenant_id)->where('flash_sale_id', $sale->id)->exists();
    }

    public function updateCampaign(FlashSale $sale, array $values): void
    {
        if (! $sale->update($values)) {
            throw new \DomainException('Flash sale campaign could not be saved.');
        }
    }
}
