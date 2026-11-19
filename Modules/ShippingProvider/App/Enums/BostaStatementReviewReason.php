<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum BostaStatementReviewReason: int
{
    use IntegerEnumNames;

    case BOOKING_NOT_FOUND = 1;
    case AMBIGUOUS_BOOKING = 2;
    case CHARGE_MISMATCH = 3;
    case COLLECTION_UNVERIFIED = 4;
    case APPROVAL_MISSING = 5;
    case TIMING_MISMATCH = 6;
    case ALREADY_REMITTED = 7;
    case DUPLICATE_COLLECTION = 8;
    case TRANSFER_SHORT = 9;
    case TRANSFER_OVERAGE = 10;
    case INVALID_NET = 11;

    public function canRecheck(): bool
    {
        return in_array($this, [
            self::BOOKING_NOT_FOUND, self::AMBIGUOUS_BOOKING, self::COLLECTION_UNVERIFIED, self::APPROVAL_MISSING,
        ], true);
    }
}
