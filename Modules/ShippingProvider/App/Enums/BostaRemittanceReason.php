<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum BostaRemittanceReason: int
{
    use IntegerEnumNames;

    case BOOKING_NOT_FOUND = 1;
    case AMBIGUOUS_BOOKING = 2;
    case CHARGE_MISMATCH = 3;
    case COLLECTION_UNVERIFIED = 4;
    case APPROVAL_MISSING = 5;
    case ALREADY_REMITTED = 6;
    case TIMING_MISMATCH = 7;
}
