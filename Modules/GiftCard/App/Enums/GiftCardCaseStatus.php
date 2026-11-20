<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Enums;

enum GiftCardCaseStatus: int
{
    case OPEN = 1;
    case ACKNOWLEDGED = 2;
    case INVESTIGATING = 3;
    case RESOLVED = 4;
    case DISMISSED = 5;

    use GiftCardEnumHelpers;

    public function isClosed(): bool
    {
        return in_array($this, [self::RESOLVED, self::DISMISSED], true);
    }
}
