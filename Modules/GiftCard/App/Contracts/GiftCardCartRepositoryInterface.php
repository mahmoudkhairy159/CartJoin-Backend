<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Contracts;

use Illuminate\Support\Collection;
use Modules\GiftCard\App\Models\CartGiftCardApplication;

interface GiftCardCartRepositoryInterface
{
    public function apply(int $tenantId, int $cartId, int $cardId, int $currencyId, string $amount): CartGiftCardApplication;

    public function remove(int $tenantId, int $cartId, int $applicationId): void;

    public function clearCart(int $tenantId, int $cartId): void;

    public function forCart(int $tenantId, int $cartId): Collection;
}
