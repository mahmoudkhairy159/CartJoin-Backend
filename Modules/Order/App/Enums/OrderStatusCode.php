<?php

declare(strict_types=1);

namespace Modules\Order\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum OrderStatusCode: int
{
    use IntegerEnumNames;

    case PENDING = 1;
    case CONFIRMED = 2;
    case PROCESSING = 3;
    case SHIPPED = 4;
    case DELIVERED = 5;
    case CANCELLED = 6;
    case REFUND_REQUESTED = 7;
    case REFUNDED = 8;
}
