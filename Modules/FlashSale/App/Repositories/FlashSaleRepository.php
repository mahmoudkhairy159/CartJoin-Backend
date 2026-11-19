<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Models\FlashSaleProduct;

class FlashSaleRepository extends CustomBaseRepository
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
}
