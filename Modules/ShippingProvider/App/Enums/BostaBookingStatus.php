<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum BostaBookingStatus: int
{
    use IntegerEnumNames;

    case QUEUED = 1;
    case SUBMITTING = 2;
    case BOOKED = 3;
    case REVIEW = 4;
    case FAILED = 5;
    case CLOSED = 6;
}
