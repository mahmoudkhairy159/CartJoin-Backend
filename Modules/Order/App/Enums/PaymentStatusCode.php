<?php

declare(strict_types=1);

namespace Modules\Order\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum PaymentStatusCode: int
{
    use IntegerEnumNames;

    case PENDING = 1;
    case AWAITING_CONFIRMATION = 2;
    case PENDING_APPROVAL = 3;
    case PAID = 4;
    case FAILED = 5;
    case REFUNDED = 6;
    case PARTIAL_REFUND = 7;
    // BE-3: an online attempt whose intent TTL lapsed with the provider
    // reporting no capture (or still unknown). Zero is never a value.
    case EXPIRED = 8;
}
