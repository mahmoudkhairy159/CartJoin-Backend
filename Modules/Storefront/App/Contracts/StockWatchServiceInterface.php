<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Contracts;

interface StockWatchServiceInterface
{
    public function update(int $tenantId, int $userId, int $variantId, bool $watch): void;

    public function watching(int $tenantId, int $userId, int $variantId): bool;

    public function notifyAvailable(int $tenantId): void;
}
