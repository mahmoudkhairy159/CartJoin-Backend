<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\FlashSale\App\Models\FlashSale;

interface FlashSaleRepositoryInterface extends CrudRepositoryInterface
{
    public function overlappingVariant(FlashSale $sale, array $variantIds): ?int;

    public function slugExists(int $tenantId, string $locale, string $slug, ?int $exceptId): bool;

    public function lockSale(FlashSale $sale): FlashSale;

    public function lockTenant(int $tenantId): void;

    public function inTenant(int $tenantId): Builder;

    public function publishedCampaigns(): Builder;

    public function hasProposals(FlashSale $sale): bool;

    public function updateCampaign(FlashSale $sale, array $values): void;
}
