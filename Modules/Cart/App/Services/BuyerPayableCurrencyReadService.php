<?php

declare(strict_types=1);

namespace Modules\Cart\App\Services;

use Modules\Cart\App\Repositories\CartRepository;
use Modules\Pricing\App\Contracts\BuyerPayableCurrencyInterface;

final readonly class BuyerPayableCurrencyReadService implements BuyerPayableCurrencyInterface
{
    public function __construct(private CartRepository $carts) {}

    public function activeCurrency(int $tenantId, int $buyerId): ?array
    {
        $cart = $this->carts->findActiveForBuyer($tenantId, $buyerId);

        return $cart === null ? null : [
            'id' => (int) $cart->currency_id,
            'code' => $cart->currency?->code ?? (string) config('cart.default_currency', 'USD'),
        ];
    }
}
