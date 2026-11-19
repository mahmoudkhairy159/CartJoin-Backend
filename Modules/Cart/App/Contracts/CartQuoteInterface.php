<?php

declare(strict_types=1);

namespace Modules\Cart\App\Contracts;

use Illuminate\Support\Collection;
use Modules\Cart\App\DTOs\CartQuote;
use Modules\Cart\App\Models\Cart;
use Modules\Coupon\App\DTOs\CouponDiscountResult;

interface CartQuoteInterface
{
    public function previewCoupon(int $tenantId, int $userId, string $code): CouponDiscountResult;

    public function priceLines(Cart $cart, ?Collection $items = null): array;

    public function quote(Cart $cart, array $prices, ?string $shipping = null, ?string $code = null): CartQuote;
}
