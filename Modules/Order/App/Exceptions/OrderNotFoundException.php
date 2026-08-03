<?php

declare(strict_types=1);

namespace Modules\Order\App\Exceptions;

use RuntimeException;

class OrderNotFoundException extends RuntimeException
{
    public function __construct(
        int $orderId,
        string $message = 'Order not found.',
        int $code = 404,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
