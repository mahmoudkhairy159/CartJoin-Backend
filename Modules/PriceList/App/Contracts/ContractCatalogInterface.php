<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\PriceList\App\DTOs\ContractBuyer;

interface ContractCatalogInterface
{
    public function enabled(int $tenantId): bool;

    public function buyer(int $tenantId, ?int $userId, ?int $previewChannelId = null): ContractBuyer;

    public function browsing(Builder $products): Builder;

    public function canSee(int $tenantId, int $productId, ContractBuyer $buyer): bool;

    public function hasRestrictedProducts(int $tenantId): bool;

    public function customerExists(int $tenantId, int $buyerId): bool;
}
