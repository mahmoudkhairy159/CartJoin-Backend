<?php

declare(strict_types=1);

namespace Modules\Cart\App\Exceptions;

use RuntimeException;

class CartItemNotFoundException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Cart item not found.');
    }
}
