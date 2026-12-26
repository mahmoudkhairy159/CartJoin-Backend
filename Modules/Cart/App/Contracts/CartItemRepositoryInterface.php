<?php

declare(strict_types=1);

namespace Modules\Cart\App\Contracts;

use Modules\Cart\App\Models\CartItem;

interface CartItemRepositoryInterface
{
    public function findForBuyer(int $tenantId, int $userId, int $itemId): ?CartItem;

    public function lockLine(int $tenantId, int $cartId, int $itemId): ?CartItem;
}
