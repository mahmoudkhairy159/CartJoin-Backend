<?php

declare(strict_types=1);

namespace Modules\Cart\App\Exceptions;

final class InactiveCartVariant extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct(__('cart::app.cart-item.variant-inactive'));
    }
}
