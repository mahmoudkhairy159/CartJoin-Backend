<?php

declare(strict_types=1);

namespace Modules\Cart\App\Exceptions;

use RuntimeException;

final class CartItemLimitReachedException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(__('cart::app.cart-item.limit-reached'));
    }
}
