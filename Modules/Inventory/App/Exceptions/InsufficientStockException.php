<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Exceptions;

use RuntimeException;

class InsufficientStockException extends RuntimeException
{
    public function __construct(int $variantId, int $requested)
    {
        parent::__construct("Insufficient stock for variant {$variantId}: requested {$requested}.");
    }
}
