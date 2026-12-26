<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\FlashSale\App\Models\FlashSale;

interface FlashSaleStorefrontInterface
{
    public function listing(int $tenantId, int $currencyId, bool $upcoming, int $perPage): LengthAwarePaginator;

    public function visibleSale(int $tenantId, string $slug, ?CarbonImmutable $at = null): FlashSale;

    public function detail(int $tenantId, string $slug, int $currencyId, int $page, int $perPage): FlashSale;

    public function hasSellableProducts(int $tenantId, int $campaignId): bool;

    public function forVariants(int $tenantId, int $currencyId, array $variantIds): array;
}
