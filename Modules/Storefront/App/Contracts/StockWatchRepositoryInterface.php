<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Contracts;

use Modules\Product\App\Models\ProductVariant;
use Modules\Storefront\App\Models\StockWatch;
use Modules\User\App\Models\User;

interface StockWatchRepositoryInterface
{
    public function activeBuyer(int $tenantId, int $userId): ?User;

    public function variant(int $tenantId, int $variantId): ?ProductVariant;

    public function watching(int $tenantId, int $userId, int $variantId): bool;

    public function subscribe(int $tenantId, int $userId, int $variantId): void;

    public function unsubscribe(int $tenantId, int $userId, int $variantId): void;

    public function availableQuantity(int $tenantId, int $variantId): ?int;

    public function readyWatchIds(int $tenantId): iterable;

    public function lockWatch(int $tenantId, int $watchId): ?StockWatch;

    public function consume(StockWatch $watch): void;
}
